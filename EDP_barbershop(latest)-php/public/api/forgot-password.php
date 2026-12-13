<?php
declare(strict_types=1);

header('Content-Type: application/json');
require_once __DIR__ . '/../../db/database.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    echo json_encode(['ok' => false, 'message' => 'Method not allowed.']);
    exit;
}

$body = json_decode(file_get_contents('php://input'), true) ?? [];
$username = strtolower(trim((string) ($body['username'] ?? '')));
$displayName = trim((string) ($body['display_name'] ?? ''));
$password = (string) ($body['password'] ?? '');

if ($username === '' || $displayName === '' || $password === '') {
    http_response_code(400);
    echo json_encode(['ok' => false, 'message' => 'Please complete all fields.']);
    exit;
}
if (strlen($password) < 6) {
    http_response_code(400);
    echo json_encode(['ok' => false, 'message' => 'Your new password must have at least 6 characters.']);
    exit;
}

$pdo = get_pdo();
$user = find_user_by_username($pdo, $username);

// Password recovery is available to client accounts only. Keep the same response
// for every mismatch so the endpoint does not reveal account details.
if ($user === false || $user['role'] !== 'client' || !hash_equals(mb_strtolower($user['display_name']), mb_strtolower($displayName))) {
    http_response_code(400);
    echo json_encode(['ok' => false, 'message' => 'We could not verify those client account details.']);
    exit;
}

update_client_password($pdo, (int) $user['id'], $password);
echo json_encode(['ok' => true, 'message' => 'Password updated. You can now sign in.']);
