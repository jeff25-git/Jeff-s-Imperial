<?php
/**
 * public/api/appointments.php
 * GET    — list appointments (clients see only their own; admins see all)
 * POST   — create a new appointment (client books for themselves)
 * PATCH  — mark a confirmed appointment completed (admin only)
 */

declare(strict_types=1);
session_start();
require_once __DIR__ . '/../../db/barber_access.php';
header('Content-Type: application/json');
require_once __DIR__ . '/../../db/database.php';

if (!isset($_SESSION['user'])) {
    http_response_code(401);
    echo json_encode(['ok' => false, 'message' => 'Not logged in.']);
    exit;
}

$user = $_SESSION['user'];
$isAdmin = $user['role'] === 'admin';
$pdo = get_pdo();
$method = $_SERVER['REQUEST_METHOD'];

if ($method === 'GET') {
    if (($_GET['action'] ?? '') === 'availability') {
        if ($user['role'] !== 'client') {
            http_response_code(403);
            echo json_encode(['ok' => false, 'message' => 'Only client accounts can check booking availability.']);
            exit;
        }
        $barberId = (int)($_GET['barber_id'] ?? 0);
        $serviceId = (int)($_GET['service_id'] ?? 0);
        $date = trim((string)($_GET['date'] ?? ''));
        $parsedDate = DateTimeImmutable::createFromFormat('!Y-m-d', $date, new DateTimeZone('Asia/Manila'));
        if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $date) || !$parsedDate || $parsedDate->format('Y-m-d') !== $date || $date < (new DateTimeImmutable('now', new DateTimeZone('Asia/Manila')))->format('Y-m-d')) {
            http_response_code(400);
            echo json_encode(['ok' => false, 'message' => 'Choose today or a future date.']);
            exit;
        }
        try {
            $holiday = shop_holiday_name($date);
            $closed = shop_is_closed_date($date);
            $slot = $closed ? null : check_appointment_date($pdo, (int)$user['id'], $barberId, $serviceId, $date);
            $closedMessage = $holiday ? 'The shop is closed for ' . $holiday . '.' : 'The shop is closed on Sundays.';
            echo json_encode(['ok' => true, 'available' => $slot !== null, 'closed' => $closed, 'holiday' => $holiday, 'time' => $slot['time'] ?? null, 'message' => $closed ? $closedMessage : ($slot ? 'Available. Earliest opening: ' . date('g:i A', strtotime($slot['time'])) . '.' : 'This barber is fully booked on that date. Please choose another date.')]);
        } catch (InvalidArgumentException $error) {
            http_response_code(400);
            echo json_encode(['ok' => false, 'message' => $error->getMessage()]);
        }
        exit;
    }
    if (($_GET['action'] ?? '') === 'calendar') {
        if ($user['role'] !== 'client') {
            http_response_code(403);
            echo json_encode(['ok' => false, 'message' => 'Only client accounts can check booking availability.']);
            exit;
        }
        $barberId = (int)($_GET['barber_id'] ?? 0);
        $serviceId = (int)($_GET['service_id'] ?? 0);
        $month = trim((string)($_GET['month'] ?? ''));
        $parsedMonth = DateTimeImmutable::createFromFormat('!Y-m', $month, new DateTimeZone('Asia/Manila'));
        if (!$parsedMonth || $parsedMonth->format('Y-m') !== $month) {
            http_response_code(400);
            echo json_encode(['ok' => false, 'message' => 'Choose a valid calendar month.']);
            exit;
        }
        try {
            $today = new DateTimeImmutable('today', new DateTimeZone('Asia/Manila'));
            $first = $parsedMonth->modify('first day of this month');
            $last = $parsedMonth->modify('last day of this month');
            $dates = [];
            if ($barberId > 0 && $serviceId > 0) {
                for ($day = $first; $day <= $last; $day = $day->modify('+1 day')) {
                    $date = $day->format('Y-m-d');
                    if ($day < $today) continue;
                    $holiday = shop_holiday_name($date);
                    $closed = shop_is_closed_date($date);
                    $slot = $closed ? null : check_appointment_date($pdo, (int)$user['id'], $barberId, $serviceId, $date);
                    $dates[$date] = ['available' => $slot !== null, 'closed' => $closed, 'holiday' => $holiday, 'time' => $slot['time'] ?? null];
                }
            }
            echo json_encode(['ok' => true, 'month' => $month, 'today' => $today->format('Y-m-d'), 'dates' => $dates]);
        } catch (InvalidArgumentException $error) {
            http_response_code(400);
            echo json_encode(['ok' => false, 'message' => $error->getMessage()]);
        }
        exit;
    }
    $rows = $user['role'] === 'barber'
        ? get_barber_appointments($pdo, (int) active_barber_for_user($pdo, (int) $user['id'])['id'])
        : ($isAdmin ? get_appointments($pdo) : get_appointments($pdo, (int) $user['id']));
    echo json_encode(['ok' => true, 'appointments' => $rows]);
    exit;
}

if ($method === 'POST') {
    if ($user['role'] === 'barber') {
        http_response_code(403);
        echo json_encode(['ok' => false, 'message' => 'Barber accounts cannot create client bookings.']);
        exit;
    }
    $body = json_decode(file_get_contents('php://input'), true) ?? [];

    $barberId = (int) ($body['barber_id'] ?? 0);
    $serviceId = (int) ($body['service_id'] ?? 0);
    $date = trim((string) ($body['date'] ?? ''));
    $notes = trim((string) ($body['notes'] ?? ''));

    if ($barberId <= 0 || $serviceId <= 0 || $date === '') {
        http_response_code(400);
        echo json_encode(['ok' => false, 'message' => 'Please choose a barber, service, and preferred date.']);
        exit;
    }

    if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $date)) {
        http_response_code(400);
        echo json_encode(['ok' => false, 'message' => 'Choose a valid preferred date.']);
        exit;
    }

    if ($date < date('Y-m-d')) {
        http_response_code(400);
        echo json_encode(['ok' => false, 'message' => 'You cannot book a date in the past.']);
        exit;
    }

    $clientId = $isAdmin ? (int) ($body['client_user_id'] ?? $user['id']) : (int) $user['id'];

    try {
        $id = request_automatic_appointment($pdo, $clientId, $barberId, $serviceId, $date, $notes);
    } catch (InvalidArgumentException $error) {
        http_response_code(400);
        echo json_encode(['ok' => false, 'message' => $error->getMessage()]);
        exit;
    }
    echo json_encode(['ok' => true, 'message' => 'Request received. Your automatic schedule confirmation will appear in notifications in about 5 seconds.', 'id' => $id]);
    exit;
}

if ($method === 'PATCH') {
    $isBarber = $user['role'] === 'barber';
    if (!$isAdmin && !$isBarber) {
        http_response_code(403);
        echo json_encode(['ok' => false, 'message' => 'Only admins and the assigned barber can complete appointments.']);
        exit;
    }

    $body = json_decode(file_get_contents('php://input'), true) ?? [];
    $id = (int) ($body['id'] ?? 0);
    $status = (string) ($body['status'] ?? '');

    if ($isBarber && (!isset($_SESSION['barber_action_token']) || !is_string($body['token'] ?? null) || !hash_equals($_SESSION['barber_action_token'], $body['token']))) {
        http_response_code(403);
        echo json_encode(['ok' => false, 'message' => 'Refresh the dashboard and try again.']);
        exit;
    }

    // Scheduling is automatic. Staff may only record completed visits.
    if ($status !== 'completed') {
        http_response_code(403);
        echo json_encode(['ok' => false, 'message' => 'Bookings are scheduled automatically. Only completion can be recorded here.']);
        exit;
    }

    $updated = $id > 0 && ($isBarber
        ? complete_barber_appointment($pdo, (int)$user['id'], $id)
        : update_appointment_status($pdo, $id, $status));
    if (!$updated) {
        http_response_code(400);
        $message = $isBarber
            ? 'You can complete this visit only at or after its scheduled start time, and only if it is assigned to you and still confirmed.'
            : 'Only confirmed appointments can be completed. The booking may have changed. Refresh to see its current status.';
        echo json_encode(['ok' => false, 'message' => $message]);
        exit;
    }

    echo json_encode(['ok' => true, 'message' => 'Appointment updated.']);
    exit;
}

http_response_code(405);
echo json_encode(['ok' => false, 'message' => 'Method not allowed.']);
