<?php
declare(strict_types=1);
require_once __DIR__ . '/database.php';
function verify(bool $condition, string $message): void {
    if (!$condition) throw new RuntimeException($message);
    echo "PASS: $message\n";
}
$pdo = new PDO('sqlite::memory:');
$pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
init_database($pdo);
$baseline = (int) $pdo->query('SELECT COUNT(*) FROM activity_log')->fetchColumn();
init_database($pdo);
verify((int) $pdo->query('SELECT COUNT(*) FROM activity_log')->fetchColumn() === $baseline, 'Initialization does not duplicate historical records');
$_SESSION['user'] = ['id'=>2,'username'=>'client','display_name'=>'Alex Santos','role'=>'client'];
$id = create_appointment($pdo, 2, 1, 2, date('Y-m-d'), '14:00', 'Test appointment');
$row = $pdo->query('SELECT * FROM activity_log ORDER BY id DESC LIMIT 1')->fetch(PDO::FETCH_ASSOC);
verify($row['action'] === 'Booking created' && str_contains($row['actor'], '@client'), 'Booking records the acting user');
verify(str_contains($row['details'], 'Skin Fade') && str_contains($row['details'], 'Master Reyes') && str_contains($row['details'], 'PHP 350'), 'Booking snapshots service, barber and price');
$_SESSION['user'] = ['id'=>1,'username'=>'admin','display_name'=>'Admin','role'=>'admin'];
verify(update_appointment_status($pdo, $id, 'confirmed'), 'Booking confirmation succeeds');
$row = $pdo->query('SELECT * FROM activity_log ORDER BY id DESC LIMIT 1')->fetch(PDO::FETCH_ASSOC);
verify(str_contains($row['actor'], '@admin') && str_contains($row['details'], 'previous status: pending'), 'Status change records admin and previous state');
$before = (int) $pdo->query('SELECT COUNT(*) FROM activity_log')->fetchColumn();
verify(!update_appointment_status($pdo, $id, 'pending'), 'Invalid transition rejected');
verify((int) $pdo->query('SELECT COUNT(*) FROM activity_log')->fetchColumn() === $before, 'Rejected transition does not create a success entry');
$pdo->beginTransaction();
create_service($pdo, 'Rollback service', '', 100, 20);
$pdo->rollBack();
verify((int) $pdo->query('SELECT COUNT(*) FROM activity_log')->fetchColumn() === $before, 'Activity rolls back with its business change');
update_client_password($pdo, 2, 'SecretPassword123');
$row = $pdo->query('SELECT * FROM activity_log ORDER BY id DESC LIMIT 1')->fetch(PDO::FETCH_ASSOC);
verify(str_contains($row['details'], 'password changed') && !str_contains(json_encode($row), 'SecretPassword123') && !str_contains(json_encode($row), '$2y$'), 'Password changes tracked without password or hash');
create_barber($pdo, 'Test Barber', 'Classic cuts', '');
set_barber_active($pdo, 1, false);
set_service_active($pdo, 1, false);
log_audit($pdo, 'bad-login', 'failed', 'asynchronous');
foreach (['Bookings','Accounts','Services','Barbers','Access'] as $category) {
    $result = get_activity_log($pdo, 1, $category);
    verify($result['total'] > 0 && count(array_filter($result['rows'], fn($r) => $r['category'] !== $category)) === 0, "$category filter works");
}
verify(get_activity_log($pdo, 1, 'Bookings', 'Skin Fade')['total'] >= 2, 'Search finds service details');
verify(get_activity_log($pdo, 1, '', "' OR 1=1 --")['total'] === 0, 'Search safely treats SQL as plain text');
$activity = get_activity_log($pdo);
verify(count($activity['rows']) <= 25, 'History is paginated');
echo "Activity verification complete.\n";
