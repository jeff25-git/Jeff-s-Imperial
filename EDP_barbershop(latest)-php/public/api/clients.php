<?php
/**
 * public/api/clients.php
 * GET — roster of all clients with a quick visit summary. Admins only.
 */

declare(strict_types=1);
session_start();
require_once __DIR__ . '/../../db/barber_access.php';
header('Content-Type: application/json');
require_once __DIR__ . '/../../db/database.php';

if (!isset($_SESSION['user']) || $_SESSION['user']['role'] !== 'admin') {
    http_response_code(403);
    echo json_encode(['ok' => false, 'message' => 'Admins only.']);
    exit;
}

$pdo = get_pdo();

$stmt = $pdo->query("
    SELECT u.id, u.username, u.display_name, u.created_at,
           COUNT(a.id) AS total_visits,
           SUM(CASE WHEN a.status = 'completed' THEN 1 ELSE 0 END) AS completed_visits,
           MAX(a.appointment_date) AS last_visit_date
    FROM users u
    LEFT JOIN appointments a ON a.client_user_id = u.id
    WHERE u.role = 'client'
    GROUP BY u.id
    ORDER BY u.display_name ASC
");

echo json_encode(['ok' => true, 'clients' => $stmt->fetchAll(PDO::FETCH_ASSOC)]);
