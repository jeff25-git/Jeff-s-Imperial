<?php
declare(strict_types=1);
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
require_once __DIR__ . '/database.php';
$pdo = get_pdo();
process_scheduled_appointments($pdo);
echo "Scheduling queue processed.\n";
