<?php
declare(strict_types=1);
session_start();
header('Content-Type: application/json');
header('Cache-Control: no-store');
require_once __DIR__ . '/../../db/database.php';
if (($_SESSION['user']['role'] ?? '') !== 'client') {
    http_response_code(403);
    echo json_encode(['ok' => false, 'message' => 'Please sign in as a client.']);
    exit;
}
$pdo = get_pdo();
$userId = (int) $_SESSION['user']['id'];
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $body = json_decode(file_get_contents('php://input'), true) ?? [];
    if (!isset($_SESSION['profile_token']) || !is_string($body['token'] ?? null) || !hash_equals($_SESSION['profile_token'], $body['token'])) {
        http_response_code(403);
        echo json_encode(['ok' => false, 'message' => 'Refresh the page and try again.']);
        exit;
    }
    $params = [$userId];
    $sql = "UPDATE notifications SET read_at = datetime('now') WHERE user_id = ? AND read_at IS NULL";
    if (array_key_exists('notification_id', $body)) {
        $id = filter_var($body['notification_id'], FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
        if ($id === false) {
            http_response_code(400);
            echo json_encode(['ok' => false, 'message' => 'Choose a valid notification.']);
            exit;
        }
        $sql .= ' AND id = ?';
        $params[] = $id;
    }
    $stmt = $pdo->prepare($sql);
    $stmt->execute($params);
} elseif ($_SERVER['REQUEST_METHOD'] !== 'GET') {
    http_response_code(405);
    echo json_encode(['ok' => false, 'message' => 'Method not allowed.']);
    exit;
}
$pending = $pdo->prepare("SELECT id, schedule_due_at, schedule_error FROM appointments WHERE client_user_id = ? AND status = 'pending' ORDER BY id DESC");
$pending->execute([$userId]);
echo json_encode(['ok' => true] + client_notifications($pdo, $userId) + ['pending' => $pending->fetchAll(PDO::FETCH_ASSOC)]);
