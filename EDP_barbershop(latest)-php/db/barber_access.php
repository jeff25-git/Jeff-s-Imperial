<?php
declare(strict_types=1);

require_once __DIR__ . '/database.php';

// Recheck active status on every protected API request, including old sessions.
if (($_SESSION['user']['role'] ?? '') === 'barber'
    && !active_barber_for_user(get_pdo(), (int) $_SESSION['user']['id'])) {
    unset($_SESSION['user']);
    http_response_code(403);
    echo json_encode(['ok' => false, 'message' => 'Your barber account is inactive. Contact the administrator.']);
    exit;
}
