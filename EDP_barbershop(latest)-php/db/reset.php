<?php
/**
 * db/reset.php
 * Run with: php db/reset.php
 * Wipes and reseeds the database from scratch.
 */

declare(strict_types=1);
require_once __DIR__ . '/database.php';

$pdo = get_pdo();
$pdo->exec('DROP TABLE IF EXISTS notifications;');
$pdo->exec('DROP TABLE IF EXISTS appointments;');
$pdo->exec('DROP TABLE IF EXISTS services;');
$pdo->exec('DROP TABLE IF EXISTS barbers;');
$pdo->exec('DROP TABLE IF EXISTS users;');
$pdo->exec('DROP TABLE IF EXISTS login_audit;');
init_database($pdo);

echo "Database reset complete.\n";
