<?php
declare(strict_types=1);

const SCHEDULE_DELAY_SECONDS = 5;
const SHOP_OPEN_TIME = '08:00';
const SHOP_OPEN_MINUTE = 8 * 60;
const SHOP_CLOSE_TIME = '18:00';
const SHOP_CLOSE_MINUTE = 18 * 60;

/** Recurring nationwide Philippine holidays observed as shop closure dates. */
function shop_holiday_name(string $date): ?string
{
    $parsed = DateTimeImmutable::createFromFormat('!Y-m-d', $date, new DateTimeZone('Asia/Manila'));
    if (!$parsed || $parsed->format('Y-m-d') !== $date) return null;
    $year = (int)$parsed->format('Y');
    $monthDay = $parsed->format('m-d');
    $fixed = [
        '01-01' => "New Year's Day",
        '04-09' => 'Araw ng Kagitingan',
        '05-01' => 'Labor Day',
        '06-12' => 'Independence Day',
        '08-21' => 'Ninoy Aquino Day',
        '11-01' => "All Saints' Day",
        '11-30' => 'Bonifacio Day',
        '12-08' => 'Feast of the Immaculate Conception',
        '12-25' => 'Christmas Day',
        '12-30' => 'Rizal Day',
        '12-31' => "New Year's Eve",
    ];
    if (isset($fixed[$monthDay])) return $fixed[$monthDay];

    $lastDay = new DateTimeImmutable($year . '-08-31', new DateTimeZone('Asia/Manila'));
    $daysSinceMonday = ((int)$lastDay->format('N') + 6) % 7;
    $lastMonday = $lastDay->modify('-' . $daysSinceMonday . ' days');
    if ($parsed->format('Y-m-d') === $lastMonday->format('Y-m-d')) return 'National Heroes Day';

    // Gregorian Easter calculation gives the movable Holy Week closure dates.
    $a = $year % 19; $b = intdiv($year, 100); $c = $year % 100;
    $d = intdiv($b, 4); $e = $b % 4; $f = intdiv($b + 8, 25);
    $g = intdiv($b - $f + 1, 3); $h = (19 * $a + $b - $d - $g + 15) % 30;
    $i = intdiv($c, 4); $k = $c % 4; $l = (32 + 2 * $e + 2 * $i - $h - $k) % 7;
    $m = intdiv($a + 11 * $h + 22 * $l, 451);
    $easterMonth = intdiv($h + $l - 7 * $m + 114, 31);
    $easterDay = (($h + $l - 7 * $m + 114) % 31) + 1;
    $easter = new DateTimeImmutable(sprintf('%04d-%02d-%02d', $year, $easterMonth, $easterDay), new DateTimeZone('Asia/Manila'));
    foreach ([-3 => 'Maundy Thursday', -2 => 'Good Friday', -1 => 'Black Saturday'] as $days => $name) {
        if ($parsed->format('Y-m-d') === $easter->modify($days . ' days')->format('Y-m-d')) return $name;
    }
    return null;
}

function shop_is_closed_date(string $date): bool
{
    $day = DateTimeImmutable::createFromFormat('!Y-m-d', $date, new DateTimeZone('Asia/Manila'));
    return $day !== false && ($day->format('N') === '7' || shop_holiday_name($date) !== null);
}

function init_scheduling(PDO $pdo): void
{
    $columns = $pdo->query('PRAGMA table_info(appointments)')->fetchAll(PDO::FETCH_COLUMN, 1);
    foreach (['schedule_due_at' => 'INTEGER DEFAULT NULL', 'requested_date' => 'TEXT DEFAULT NULL', 'requested_time' => 'TEXT DEFAULT NULL', 'schedule_error' => "TEXT NOT NULL DEFAULT ''"] as $name => $type) {
        if (!in_array($name, $columns, true)) $pdo->exec("ALTER TABLE appointments ADD COLUMN $name $type");
    }
    $pdo->exec("CREATE TABLE IF NOT EXISTS notifications (
        id INTEGER PRIMARY KEY AUTOINCREMENT,
        user_id INTEGER NOT NULL REFERENCES users(id),
        appointment_id INTEGER NOT NULL REFERENCES appointments(id),
        kind TEXT NOT NULL,
        message TEXT NOT NULL,
        read_at TEXT DEFAULT NULL,
        created_at TEXT NOT NULL DEFAULT (datetime('now')),
        UNIQUE(appointment_id, kind)
    );
    CREATE INDEX IF NOT EXISTS notifications_user_id ON notifications(user_id, id);
    CREATE INDEX IF NOT EXISTS appointments_schedule_due ON appointments(schedule_due_at)");
    if (!in_array('schedule_due_at', $columns, true)) {
        $stmt = $pdo->prepare("UPDATE appointments SET schedule_due_at = ?, requested_date = appointment_date, requested_time = appointment_time WHERE status = 'pending' AND appointment_date >= ?");
        $stmt->execute([time() + SCHEDULE_DELAY_SECONDS, date('Y-m-d')]);
    }
}

/** Full-duration overlap checks for both the barber and the client. */
function find_schedule_slot(PDO $pdo, int $clientId, int $barberId, int $duration, string $date, string $time, int $now, int $excludeId = 0, int $days = 30): ?array
{
    if ($duration <= 0 || $duration > 480) return null;
    $zone = new DateTimeZone('Asia/Manila');
    $requested = new DateTimeImmutable($date . ' ' . $time, $zone);
    $earliest = max($requested->getTimestamp(), $now);
    $day = (new DateTimeImmutable('@' . $earliest))->setTimezone($zone)->setTime(0, 0);
    $busy = $pdo->prepare("SELECT a.appointment_time, s.duration_minutes FROM appointments a JOIN services s ON s.id = a.service_id
        WHERE a.appointment_date = ? AND (a.barber_id = ? OR a.client_user_id = ?) AND a.id != ? AND a.status IN ('pending','confirmed','completed')");
    for ($i = 0; $i < $days; $i++, $day = $day->modify('+1 day')) {
        if (shop_is_closed_date($day->format('Y-m-d'))) continue;
        $busy->execute([$day->format('Y-m-d'), $barberId, $clientId, $excludeId]);
        $occupied = $busy->fetchAll(PDO::FETCH_ASSOC);
        // Offer starts on five-minute boundaries, always finishing by closing time.
        for ($minute = SHOP_OPEN_MINUTE; $minute + $duration <= SHOP_CLOSE_MINUTE; $minute += 5) {
            $candidate = $day->setTime(intdiv($minute, 60), $minute % 60);
            if ($candidate->getTimestamp() < $earliest) continue;
            foreach ($occupied as $booking) {
                [$hour, $min] = array_map('intval', explode(':', $booking['appointment_time']));
                $start = $hour * 60 + $min;
                if ($minute < $start + (int)$booking['duration_minutes'] && $minute + $duration > $start) continue 2;
            }
            return ['date' => $day->format('Y-m-d'), 'time' => $candidate->format('H:i')];
        }
    }
    return null;
}

/** Date-only requests search from opening time; clients do not select a time. */
function request_automatic_appointment(PDO $pdo, int $clientId, int $barberId, int $serviceId, string $date, string $notes = '', ?int $now = null): int
{
    $now ??= time();
    $zone = new DateTimeZone('Asia/Manila');
    $parsed = DateTimeImmutable::createFromFormat('!Y-m-d', $date, $zone);
    if (!$parsed || $parsed->format('Y-m-d') !== $date) throw new InvalidArgumentException('Choose a valid preferred date.');
    if ($date < (new DateTimeImmutable('@' . $now))->setTimezone($zone)->format('Y-m-d')) throw new InvalidArgumentException('Choose today or a future date.');
    if (shop_is_closed_date($date)) throw new InvalidArgumentException(shop_holiday_name($date) ? 'The shop is closed for ' . shop_holiday_name($date) . '. Please choose another date.' : 'The shop is closed on Sundays. Choose another date.');
    $pdo->exec('BEGIN IMMEDIATE');
    try {
        $stmt = $pdo->prepare("SELECT s.duration_minutes FROM services s JOIN barbers b ON b.id = ? JOIN users u ON u.id = ? AND u.role = 'client' WHERE s.id = ? AND s.active = 1 AND b.active = 1");
        $stmt->execute([$barberId, $clientId, $serviceId]);
        $duration = $stmt->fetchColumn();
        if ($duration === false) throw new InvalidArgumentException('Choose an available barber and service.');
        $slot = find_schedule_slot($pdo, $clientId, $barberId, (int)$duration, $date, SHOP_OPEN_TIME, $now + SCHEDULE_DELAY_SECONDS, 0, 1);
        if (!$slot || $slot['date'] !== $date) throw new InvalidArgumentException('That date is fully booked with this barber. Please choose another date.');
        $id = create_appointment($pdo, $clientId, $barberId, $serviceId, $slot['date'], $slot['time'], $notes);
        $stmt = $pdo->prepare('UPDATE appointments SET schedule_due_at = ?, requested_date = ?, requested_time = ? WHERE id = ?');
        $stmt->execute([$now + SCHEDULE_DELAY_SECONDS, $date, SHOP_OPEN_TIME, $id]);
        $pdo->exec('COMMIT');
        return $id;
    } catch (Throwable $error) {
        $pdo->exec('ROLLBACK');
        throw $error;
    }
}

/** Return the earliest opening on the requested date, if one exists. */
function check_appointment_date(PDO $pdo, int $clientId, int $barberId, int $serviceId, string $date, ?int $now = null): ?array
{
    $now ??= time();
    $stmt = $pdo->prepare("SELECT s.duration_minutes FROM services s JOIN barbers b ON b.id = ? AND b.active = 1 JOIN users u ON u.id = ? AND u.role = 'client' WHERE s.id = ? AND s.active = 1");
    $stmt->execute([$barberId, $clientId, $serviceId]);
    $duration = $stmt->fetchColumn();
    if ($duration === false) throw new InvalidArgumentException('Choose an available barber and service first.');
    if (shop_is_closed_date($date)) return null;
    $slot = find_schedule_slot($pdo, $clientId, $barberId, (int)$duration, $date, SHOP_OPEN_TIME, $now, 0, 1);
    return $slot && $slot['date'] === $date ? $slot : null;
}

/** Reserve immediately, then release the automatic confirmation after five seconds. */
function request_scheduled_appointment(PDO $pdo, int $clientId, int $barberId, int $serviceId, string $date, string $time, string $notes, ?int $now = null): int
{
    $now ??= time();
    $parsed = DateTimeImmutable::createFromFormat('!Y-m-d H:i', $date . ' ' . $time, new DateTimeZone('Asia/Manila'));
    if (!$parsed || $parsed->format('Y-m-d H:i') !== "$date $time") throw new InvalidArgumentException('Choose a valid preferred date and time.');
    if ($date < date('Y-m-d', $now)) throw new InvalidArgumentException('Choose today or a future date.');
    if (shop_is_closed_date($date)) throw new InvalidArgumentException(shop_holiday_name($date) ? 'The shop is closed for ' . shop_holiday_name($date) . '. Please choose another date.' : 'The shop is closed on Sundays. Choose another date.');
    if ($time < SHOP_OPEN_TIME || $time >= SHOP_CLOSE_TIME) throw new InvalidArgumentException('Choose a preferred time between 8:00 AM and 6:00 PM.');
    $pdo->exec('BEGIN IMMEDIATE');
    try {
        $stmt = $pdo->prepare("SELECT s.duration_minutes FROM services s JOIN barbers b ON b.id = ? JOIN users u ON u.id = ? AND u.role = 'client' WHERE s.id = ? AND s.active = 1 AND b.active = 1");
        $stmt->execute([$barberId, $clientId, $serviceId]);
        $duration = $stmt->fetchColumn();
        if ($duration === false) throw new InvalidArgumentException('Choose an available barber, service and client account.');
        $slot = find_schedule_slot($pdo, $clientId, $barberId, (int)$duration, $date, $time, $now + SCHEDULE_DELAY_SECONDS);
        if (!$slot) throw new InvalidArgumentException('No available appointment was found within 30 days. Try another barber or date.');
        $id = create_appointment($pdo, $clientId, $barberId, $serviceId, $slot['date'], $slot['time'], $notes);
        $stmt = $pdo->prepare('UPDATE appointments SET schedule_due_at = ?, requested_date = ?, requested_time = ? WHERE id = ?');
        $stmt->execute([$now + SCHEDULE_DELAY_SECONDS, $date, $time, $id]);
        $pdo->exec('COMMIT');
        return $id;
    } catch (Throwable $error) {
        $pdo->exec('ROLLBACK');
        throw $error;
    }
}

function process_scheduled_appointments(PDO $pdo, ?int $now = null): void
{
    $now ??= time();
    $check = $pdo->prepare("SELECT 1 FROM appointments WHERE status = 'pending' AND schedule_due_at <= ? LIMIT 1");
    $check->execute([$now]);
    if (!$check->fetchColumn()) return;
    $pdo->exec('BEGIN IMMEDIATE');
    $previousActor = $GLOBALS['activity_actor_override'] ?? null;
    $GLOBALS['activity_actor_override'] = 'Automatic scheduler';
    try {
        $stmt = $pdo->prepare("SELECT a.*, s.name AS service_name, s.duration_minutes, s.active AS service_active, b.name AS barber_name, b.active AS barber_active FROM appointments a JOIN services s ON s.id = a.service_id JOIN barbers b ON b.id = a.barber_id WHERE a.status = 'pending' AND a.schedule_due_at <= ? ORDER BY a.schedule_due_at, a.id");
        $stmt->execute([$now]);
        $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);
        foreach ($rows as $row) {
            $slot = $row['service_active'] && $row['barber_active']
                ? find_schedule_slot($pdo, (int)$row['client_user_id'], (int)$row['barber_id'], (int)$row['duration_minutes'], $row['appointment_date'], $row['appointment_time'], $now, (int)$row['id']) : null;
            if (!$slot) {
                $message = 'Booking #' . $row['id'] . ' needs a new barber or service. Please contact the shop to arrange your schedule.';
                $update = $pdo->prepare("UPDATE appointments SET schedule_due_at = NULL, schedule_error = ? WHERE id = ?");
                $update->execute([$message, $row['id']]);
                $kind = 'schedule_unavailable';
            } else {
                $update = $pdo->prepare("UPDATE appointments SET appointment_date = ?, appointment_time = ?, status = 'confirmed', schedule_due_at = NULL, schedule_error = '' WHERE id = ? AND status = 'pending'");
                $update->execute([$slot['date'], $slot['time'], $row['id']]);
                $message = 'Booking #' . $row['id'] . ' confirmed: ' . $row['service_name'] . ' with ' . $row['barber_name'] . ' on ' . date('F j, Y', strtotime($slot['date'])) . ' at ' . date('g:i A', strtotime($slot['time'])) . '.';
                $kind = 'schedule_confirmed';
            }
            $notification = $pdo->prepare('INSERT OR IGNORE INTO notifications(user_id, appointment_id, kind, message) VALUES (?, ?, ?, ?)');
            $notification->execute([$row['client_user_id'], $row['id'], $kind, $message]);
        }
        $pdo->exec('COMMIT');
    } catch (Throwable $error) {
        $pdo->exec('ROLLBACK');
        throw $error;
    } finally {
        $GLOBALS['activity_actor_override'] = $previousActor;
    }
}

function client_notifications(PDO $pdo, int $userId): array
{
    $stmt = $pdo->prepare('SELECT id, appointment_id, message, read_at, created_at FROM notifications WHERE user_id = ? ORDER BY id DESC LIMIT 20');
    $stmt->execute([$userId]);
    $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);
    $count = $pdo->prepare('SELECT COUNT(*) FROM notifications WHERE user_id = ? AND read_at IS NULL');
    $count->execute([$userId]);
    return ['notifications' => $rows, 'unread' => (int)$count->fetchColumn()];
}
