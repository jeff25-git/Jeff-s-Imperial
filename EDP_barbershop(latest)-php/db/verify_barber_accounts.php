<?php
declare(strict_types=1);
require_once __DIR__ . '/database.php';
function check(bool $value, string $message): void {
    if (!$value) throw new RuntimeException($message);
    echo "PASS: $message\n";
}
$pdo = new PDO('sqlite::memory:');
$pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
$pdo->exec("CREATE TABLE users (id INTEGER PRIMARY KEY AUTOINCREMENT, username TEXT UNIQUE NOT NULL, password_hash TEXT NOT NULL, role TEXT NOT NULL CHECK(role IN ('admin','client')), display_name TEXT NOT NULL, created_at TEXT NOT NULL DEFAULT (datetime('now')), image_path TEXT NOT NULL DEFAULT '')");
$hash = password_hash('KeepMe123', PASSWORD_BCRYPT);
$stmt = $pdo->prepare("INSERT INTO users (username, password_hash, role, display_name, image_path) VALUES ('existing', ?, 'client', 'Existing Client', 'keep.jpg')");
$stmt->execute([$hash]);
$before = $pdo->query('SELECT * FROM users')->fetch(PDO::FETCH_ASSOC);
init_database($pdo);
$after = $pdo->query('SELECT * FROM users WHERE id = 1')->fetch(PDO::FETCH_ASSOC);
unset($after['barber_id']);
check($before === $after, 'Migration preserves existing account data');
check((int) $pdo->query("SELECT COUNT(*) FROM users WHERE role = 'barber'")->fetchColumn() === 5, 'Every active seeded barber gets an account');
$user = find_user_by_username($pdo, 'barber.1');
check(password_verify('Barber@123', $user['password_hash']), 'Initial barber password works');
init_database($pdo);
check(find_user_by_username($pdo, 'barber.1')['password_hash'] === $user['password_hash'], 'Repeated initialization preserves passwords');
check((int) $pdo->query("SELECT COUNT(*) FROM users WHERE role = 'barber'")->fetchColumn() === 5, 'Repeated initialization does not duplicate accounts');
set_barber_active($pdo, 1, false);
check(active_barber_for_user($pdo, (int) $user['id']) === false, 'Inactive barber loses access');
set_barber_active($pdo, 1, true);
check(active_barber_for_user($pdo, (int) $user['id']) !== false, 'Reactivation restores linked account');
$id = create_barber($pdo, 'New Barber', 'Cuts', '');
check(find_user_by_username($pdo, 'barber.' . $id)['barber_id'] === $id, 'New barber gets linked login');
foreach (get_barber_appointments($pdo, 1) as $appointment) check((int) $appointment['barber_id'] === 1, 'Appointment query stays scoped to barber');

if (in_array('--initialize', $argv, true)) {
    $live = get_pdo();
    echo "\nActive barber accounts:\n";
    foreach ($live->query("SELECT b.name, u.username FROM barbers b JOIN users u ON u.barber_id = b.id WHERE b.active = 1 ORDER BY b.id") as $row) {
        echo $row['name'] . ' | ' . $row['username'] . "\n";
    }
}
