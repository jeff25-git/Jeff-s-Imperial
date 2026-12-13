<?php
/**
 * public/api/stats.php
 * GET — dashboard stats, scoped to the logged-in user's role.
 */

declare(strict_types=1);
session_start();
require_once __DIR__ . '/../../db/barber_access.php';
header('Content-Type: application/json');
header('Cache-Control: no-store');
require_once __DIR__ . '/../../db/database.php';

if (!isset($_SESSION['user'])) {
    http_response_code(401);
    echo json_encode(['ok' => false, 'message' => 'Not logged in.']);
    exit;
}

$user = $_SESSION['user'];
$pdo = get_pdo();

if ($user['role'] === 'barber') {
    $barber = active_barber_for_user($pdo, (int) $user['id']);
    $appointments = get_barber_appointments($pdo, (int) $barber['id']);
    echo json_encode(['ok' => true, 'stats' => ['appointments_total' => count($appointments)]]);
} elseif ($user['role'] === 'admin') {
    echo json_encode(['ok' => true, 'stats' => get_admin_stats($pdo)]);
} else {
    echo json_encode(['ok' => true, 'stats' => get_client_stats($pdo, (int) $user['id'])]);
}
