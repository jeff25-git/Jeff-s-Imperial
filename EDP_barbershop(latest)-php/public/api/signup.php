<?php
declare(strict_types=1);

session_start();
header('Content-Type: application/json');
require_once __DIR__ . '/../../db/database.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    echo json_encode(['ok' => false, 'message' => 'Method not allowed.']);
    exit;
}

$body = json_decode(file_get_contents('php://input'), true) ?? [];
$displayName = trim((string) ($body['display_name'] ?? ''));
$username = strtolower(trim((string) ($body['username'] ?? '')));
$password = (string) ($body['password'] ?? '');

if (mb_strlen($displayName) < 2 || mb_strlen($displayName) > 60) {
    http_response_code(400);
    echo json_encode(['ok' => false, 'message' => 'Please enter your name (2–60 characters).']);
    exit;
}
if (!preg_match('/^[a-zA-Z0-9_.-]{3,30}$/', $username)) {
    http_response_code(400);
    echo json_encode(['ok' => false, 'message' => 'Username must be 3–30 characters and use letters, numbers, dots, hyphens, or underscores.']);
    exit;
}
if (strlen($password) < 6) {
    http_response_code(400);
    echo json_encode(['ok' => false, 'message' => 'Choose a password with at least 6 characters.']);
    exit;
}

$pdo = get_pdo();
if (find_user_by_username($pdo, $username) !== false) {
    http_response_code(409);
    echo json_encode(['ok' => false, 'message' => 'That username is already taken. Try another one.']);
    exit;
}

try {
    $user = create_client_user($pdo, $displayName, $username, $password);
    $_SESSION['user'] = $user;
    echo json_encode(['ok' => true, 'message' => 'Your client account is ready.', 'user' => $user]);
} catch (PDOException $e) {
    http_response_code(500);
    echo json_encode(['ok' => false, 'message' => 'We could not create your account. Please try again.']);
}
