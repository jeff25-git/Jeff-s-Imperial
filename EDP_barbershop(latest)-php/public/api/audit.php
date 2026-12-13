<?php
/**
 * public/api/audit.php
 * GET — searchable, paginated website activity. Admins only.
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
header('Cache-Control: no-store');
$category = is_string($_GET['category'] ?? null) ? $_GET['category'] : '';
$search = is_string($_GET['search'] ?? null) ? trim($_GET['search']) : '';
echo json_encode(['ok' => true, 'activity' => get_activity_log($pdo, max(1, (int) ($_GET['page'] ?? 1)), $category, $search)]);
