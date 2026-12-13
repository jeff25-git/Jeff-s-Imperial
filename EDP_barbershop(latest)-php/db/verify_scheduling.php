<?php
declare(strict_types=1);
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
require_once __DIR__ . '/database.php';
function scheduling_check(bool $condition, string $message): void {
    if (!$condition) throw new RuntimeException($message);
    echo "PASS: $message\n";
}
$pdo = new PDO('sqlite::memory:');
$pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
init_database($pdo);
$pdo->exec('UPDATE appointments SET schedule_due_at = NULL');
$now = (new DateTimeImmutable('2030-01-10 08:00', new DateTimeZone('Asia/Manila')))->getTimestamp();
$_SESSION['user'] = ['id'=>2, 'username'=>'client', 'role'=>'client', 'display_name'=>'Alex Santos'];
$first = request_scheduled_appointment($pdo, 2, 1, 2, '2030-01-10', '10:00', '', $now);
$second = request_scheduled_appointment($pdo, 3, 1, 2, '2030-01-10', '10:00', '', $now);
$third = request_scheduled_appointment($pdo, 2, 2, 1, '2030-01-10', '10:00', '', $now);
$get = static function (int $id) use ($pdo): array {
    $stmt = $pdo->prepare('SELECT * FROM appointments WHERE id = ?');
    $stmt->execute([$id]); return $stmt->fetch(PDO::FETCH_ASSOC);
};
scheduling_check($get($first)['appointment_time'] === '10:00', 'Free preferred time is reserved');
scheduling_check($get($second)['appointment_time'] === '10:45', 'Same barber cannot overlap during full service duration');
scheduling_check($get($third)['appointment_time'] === '10:45', 'Client cannot overlap bookings with different barbers');
$late = request_scheduled_appointment($pdo, 4, 3, 2, '2030-01-10', '17:30', '', $now);
scheduling_check($get($late)['appointment_date'] === '2030-01-11' && $get($late)['appointment_time'] === '08:00', 'Service must finish before closing, otherwise use next day');
$adjacent = find_schedule_slot($pdo, 4, 1, 30, '2030-01-10', '11:30', $now);
scheduling_check($adjacent['time'] === '11:30', 'Adjacent appointments are allowed');
process_scheduled_appointments($pdo, $now + SCHEDULE_DELAY_SECONDS - 1);
scheduling_check($get($first)['status'] === 'pending', 'No early confirmation');
process_scheduled_appointments($pdo, $now + SCHEDULE_DELAY_SECONDS);
scheduling_check($get($first)['status'] === 'confirmed', 'Confirmation runs after five seconds');
$messages = client_notifications($pdo, 2);
scheduling_check($messages['unread'] === 2 && str_contains($messages['notifications'][1]['message'], 'January 10, 2030 at 10:00 AM'), 'Client receives full confirmed schedule');
scheduling_check(client_notifications($pdo, 3)['unread'] === 1, 'Notifications stay scoped to their client');
$count = (int)$pdo->query('SELECT COUNT(*) FROM notifications')->fetchColumn();
process_scheduled_appointments($pdo, $now + SCHEDULE_DELAY_SECONDS + 1);
scheduling_check((int)$pdo->query('SELECT COUNT(*) FROM notifications')->fetchColumn() === $count, 'Repeated polling does not duplicate notifications');
scheduling_check((int)$pdo->query("SELECT COUNT(*) FROM activity_log WHERE actor = 'Automatic scheduler' AND action = 'Booking updated'")->fetchColumn() >= 4, 'System confirmations have correct activity attribution');
foreach ([['2030-02-30','10:00'], ['2030-01-10','03:00'], ['2020-01-01','10:00']] as [$date, $time]) {
    try { request_scheduled_appointment($pdo, 2, 1, 1, $date, $time, '', $now); throw new RuntimeException('Invalid request accepted'); }
    catch (InvalidArgumentException $expected) { echo "PASS: Invalid date/time rejected\n"; }
}
$unavailable = request_scheduled_appointment($pdo, 2, 4, 1, '2030-01-12', '10:00', '', $now);
set_barber_active($pdo, 4, false);
process_scheduled_appointments($pdo, $now + SCHEDULE_DELAY_SECONDS);
scheduling_check($get($unavailable)['status'] === 'pending' && $get($unavailable)['schedule_error'] !== '', 'Unavailable barber triggers a client explanation rather than false confirmation');
scheduling_check((int)$pdo->query("SELECT COUNT(*) FROM notifications WHERE kind = 'schedule_unavailable'")->fetchColumn() === 1, 'Scheduling exception creates one notification');
try { request_scheduled_appointment($pdo, 2, 4, 1, '2030-01-14', '10:00', '', $now); throw new RuntimeException('Inactive barber accepted'); }
catch (InvalidArgumentException $expected) { echo "PASS: Inactive barber request rejected\n"; }
$recovery = request_scheduled_appointment($pdo, 2, 1, 1, '2030-01-14', '10:00', '', $now);
scheduling_check($get($recovery)['status'] === 'pending', 'Failed request rolls back and releases transaction');
$dateOnly = request_automatic_appointment($pdo, 2, 1, 1, '2030-01-21', '', $now);
scheduling_check($get($dateOnly)['appointment_time'] === '08:00', 'Date-only request automatically gets earliest opening');
$nextOpening = request_automatic_appointment($pdo, 3, 1, 1, '2030-01-21', '', $now);
scheduling_check($get($nextOpening)['appointment_time'] === '08:30', 'Date-only request skips occupied time');
$allDayService = create_service($pdo, 'Full-day test', '', 100, 480);
request_automatic_appointment($pdo, 3, 5, $allDayService, '2030-01-21', '', $now);
$closingService = create_service($pdo, 'Closing-hours test', '', 100, 120);
request_automatic_appointment($pdo, 2, 5, $closingService, '2030-01-21', '', $now);
$fullDay = request_automatic_appointment($pdo, 4, 5, 1, '2030-01-21', '', $now);
scheduling_check($get($fullDay)['appointment_date'] === '2030-01-22' && $get($fullDay)['appointment_time'] === '08:00', 'Fully booked preferred date automatically moves to next available day');
$afterHours = (new DateTimeImmutable('2030-01-23 18:10', new DateTimeZone('Asia/Manila')))->getTimestamp();
$afterClosing = request_automatic_appointment($pdo, 2, 1, 1, '2030-01-23', '', $afterHours);
scheduling_check($get($afterClosing)['appointment_date'] === '2030-01-24', 'Today preference after closing schedules a future opening');
echo "Automatic scheduling verification complete.\n";
