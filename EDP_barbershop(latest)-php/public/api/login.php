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

$username = strtolower(trim((string)($body['username'] ?? '')));
$password = (string)($body['password'] ?? '');
$mode = ($body['mode'] ?? '') === 'synchronous' ? 'synchronous' : 'asynchronous';

$pdo = get_pdo();

log_audit($pdo, $username !== '' ? $username : '(empty)', 'attempt', $mode);

if ($username === '' || $password === '') {
    log_audit($pdo, $username !== '' ? $username : '(empty)', 'failed', $mode);
    http_response_code(400);
    echo json_encode(['ok' => false, 'message' => 'Username and password are required.']);
    exit;
}


usleep($mode === 'synchronous' ? 1_800_000 : 600_000);

$user = find_user_by_username($pdo, $username);

if ($user === false || !password_verify($password, $user['password_hash'])) {
    log_audit($pdo, $username, 'failed', $mode);
    http_response_code(401);
    echo json_encode(['ok' => false, 'message' => 'Invalid username or password.']);
    exit;
}

if ($user['role'] === 'barber' && !active_barber_for_user($pdo, (int) $user['id'])) {
    log_audit($pdo, $username, 'failed', $mode);
    http_response_code(403);
    echo json_encode(['ok' => false, 'message' => 'Your barber account is inactive. Contact the administrator.']);
    exit;
}

session_regenerate_id(true);
if ($user['role'] === 'barber' && !active_barber_for_user($pdo, (int) $user['id'])) {
    log_audit($pdo, $username, 'failed', $mode);
    http_response_code(403);
    echo json_encode(['ok' => false, 'message' => 'Your barber account is inactive. Contact the administrator.']);
    exit;
}

session_regenerate_id(true);
$_SESSION['user'] = [
    'id' => (int)$user['id'],
    'username' => $user['username'],
    'role' => $user['role'],
    'display_name' => $user['display_name'],
    'barber_id' => isset($user['barber_id']) ? (int) $user['barber_id'] : null,
    'barber_id' => isset($user['barber_id']) ? (int) $user['barber_id'] : null,
];

log_audit($pdo, $username, 'success', $mode);

echo json_encode([
    'ok' => true,
    'message' => 'Login successful.',
    'user' => $_SESSION['user'],
]);
