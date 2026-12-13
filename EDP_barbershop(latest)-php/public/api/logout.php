<?php
/**
 * public/api/logout.php
 * POST — destroys the current session.
 */

declare(strict_types=1);
session_start();
header('Content-Type: application/json');

require_once __DIR__ . '/../../db/database.php';
if (isset($_SESSION['user'])) {
    $pdo = get_pdo();
    $stmt = $pdo->prepare("INSERT INTO activity_log(actor,category,action,entity_id,details) VALUES(?, 'Access', 'Signed out', ?, ?)");
    $user = $_SESSION['user'];
    $stmt->execute([$user['display_name'] . ' (@' . $user['username'] . ', ' . $user['role'] . ')', $user['id'], '@' . $user['username'] . ' signed out']);
}
$_SESSION = [];

if (ini_get('session.use_cookies')) {
    $params = session_get_cookie_params();
    setcookie(
        session_name(),
        '',
        time() - 42000,
        $params['path'],
        $params['domain'],
        $params['secure'],
        $params['httponly']
    );
}

session_destroy();

echo json_encode(['ok' => true]);
