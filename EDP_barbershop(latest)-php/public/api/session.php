<?php
/**
 * public/api/session.php
 * GET — returns the logged-in user, or 401 if there's no session.
 */

declare(strict_types=1);
session_start();
require_once __DIR__ . '/../../db/barber_access.php';
header('Content-Type: application/json');

if (isset($_SESSION['user'])) {
    echo json_encode(['ok' => true, 'user' => $_SESSION['user']]);
} else {
    http_response_code(401);
    echo json_encode(['ok' => false, 'message' => 'Not logged in.']);
}
