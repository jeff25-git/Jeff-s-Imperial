<?php
declare(strict_types=1);
session_start();
require_once __DIR__ . '/../db/database.php';
require_once __DIR__ . '/../db/barber_profiles.php';

// Server-side guard — no session, no dashboard.
if (!isset($_SESSION['user'])) {
    header('Location: login.php');
    exit;
}

$_SESSION['profile_token'] ??= bin2hex(random_bytes(32));
if ($_SESSION['user']['role'] === 'barber') {
    header('Location: barber-dashboard.php');
    exit;
}
$user = $_SESSION['user'];
$isAdmin = $user['role'] === 'admin';
$pdo = get_pdo();
$profilePhotoStmt = $pdo->prepare('SELECT image_path FROM users WHERE id = ?');
$profilePhotoStmt->execute([(int) $user['id']]);
$profilePhoto = (string) ($profilePhotoStmt->fetchColumn() ?: '');

function h(string $s): string
{
    return htmlspecialchars($s, ENT_QUOTES, 'UTF-8');
}

function money(int $pesos): string
{
    return '₱' . number_format($pesos);
}

function prettyDate(string $ymd): string
{
    $ts = strtotime($ymd);
    if ($ts === false) return $ymd;
    return date('F j, Y', $ts);
}

function prettyTime(string $hm): string
{
    $ts = strtotime($hm);
    return $ts === false ? $hm : date('g:i A', $ts);
}

/** A visual is intentionally kept separate from service data so new admin-created
 * services still work without requiring a database migration. */
function serviceVisual(string $name, string $imagePath = ''): array
{
    if ($imagePath !== '') return [$imagePath, $name];
    $key = strtolower($name);
    $visuals = [
        'skin fade' => ['https://images.unsplash.com/photo-1503951914875-452162b0f3f1?auto=format&fit=crop&w=900&q=85', 'A precision fade in progress'],
        'beard' => ['https://images.unsplash.com/photo-1621605815971-fbc98d665033?auto=format&fit=crop&w=900&q=85', 'A barber shaping a beard'],
        'hot towel' => ['https://images.unsplash.com/photo-1512690459411-b9245aed614b?auto=format&fit=crop&w=900&q=85', 'Traditional barber tools prepared for a shave'],
        'combo' => ['https://images.unsplash.com/photo-1520338661084-680395057c93?auto=format&fit=crop&w=900&q=85', 'A professional barber at work'],
        'kid' => ['https://images.unsplash.com/photo-1512690459411-b9245aed614b?auto=format&fit=crop&w=900&q=85', 'A welcoming barbershop setting'],
        'haircut' => ['https://images.unsplash.com/photo-1520338661084-680395057c93?auto=format&fit=crop&w=900&q=85', 'A classic haircut in progress'],
    ];

    foreach ($visuals as $needle => $visual) {
        if (str_contains($key, $needle)) return $visual;
    }
    return ['images/barber-hero.jpg', 'Barbershop service'];
}

/** Booking cards stay lightweight while giving clients a little context on the barber. */
function barberBookingAge(string $name): int
{
    return [
        'Master Reyes' => 46,
        'Dominic Cruz' => 31,
        'Ken Villanueva' => 28,
        'Paolo Santos' => 30,
        'Ramil Torres' => 38,
    ][$name] ?? 30;
}

$STATUS_LABEL = ['pending' => 'Scheduling', 'confirmed' => 'Confirmed', 'completed' => 'Completed', 'cancelled' => 'Cancelled'];

// ---- Data pulled up front for first paint (no loading flash) ----
$barbers = get_barbers($pdo, false);
$services = get_services($pdo, false);
$activeServices = array_values(array_filter($services, static fn($service) => (int) $service['active'] === 1));
$serviceCatalog = array_map(static function ($service): array {
    $visual = serviceVisual($service['name'], $service['image_path'] ?? '');
    return ['id' => (int) $service['id'], 'name' => $service['name'], 'category' => $service['category'] ?? 'Adult', 'description' => $service['description'], 'price' => (int) $service['price'], 'duration' => (int) $service['duration_minutes'], 'image' => $visual[0]];
}, $activeServices);

if ($isAdmin) {
    $stats = get_admin_stats($pdo);
    $appointments = array_values(array_filter(
        get_appointments($pdo),
        static fn(array $appointment): bool => $appointment['status'] !== 'cancelled'
    ));
    $activityBarberId = filter_var($_GET['barber_id'] ?? '', FILTER_VALIDATE_INT);
    $activityBarberId = $activityBarberId && array_filter($barbers, static fn($barber) => (int)$barber['id'] === $activityBarberId) ? $activityBarberId : 0;
    $activityBarber = null;
    foreach ($barbers as $barberOption) {
        if ((int)$barberOption['id'] === $activityBarberId) { $activityBarber = $barberOption; break; }
    }
    $activityBarberName = $activityBarber['name'] ?? '';
    $activityCategory = $activityBarberName !== '' ? 'Bookings' : (is_string($_GET['category'] ?? null) ? $_GET['category'] : '');
    $activitySearch = is_string($_GET['search'] ?? null) ? trim($_GET['search']) : '';
    $activity = get_activity_log($pdo, max(1, (int) ($_GET['activity_page'] ?? 1)), $activityCategory, $activitySearch, $activityBarberName);

    $clientStmt = $pdo->query("
        SELECT u.id, u.username, u.display_name, u.created_at,
               COUNT(a.id) AS total_visits,
               SUM(CASE WHEN a.status = 'completed' THEN 1 ELSE 0 END) AS completed_visits,
               MAX(a.appointment_date) AS last_visit_date
        FROM users u
        LEFT JOIN appointments a ON a.client_user_id = u.id
        WHERE u.role = 'client'
        GROUP BY u.id ORDER BY u.display_name ASC
    ");
    $clients = $clientStmt->fetchAll(PDO::FETCH_ASSOC);

    $todaysAppointments = array_values(array_filter($appointments, fn($a) => $a['appointment_date'] === date('Y-m-d')));
    usort($todaysAppointments, fn($a, $b) => strcmp($a['appointment_time'], $b['appointment_time']) ?: ($a['id'] <=> $b['id']));
} else {
    $stats = get_client_stats($pdo, (int) $user['id']);
    $myAppointments = get_appointments($pdo, (int) $user['id']);
    $visitHistory = get_client_visit_history($pdo, (int) $user['id']);
    $lastVisit = $visitHistory[0] ?? null;
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8" />
<meta name="viewport" content="width=device-width, initial-scale=1.0" />
<title>JEFF'S IMPERIAL — Dashboard</title>
<link rel="stylesheet" href="css/styleeee.css?v=<?= filemtime(__DIR__ . '/css/styleeee.css') ?>" />
<script src="https://cdn.jsdelivr.net/npm/sweetalert2@11"></script>
</head>
<body class="dash-page<?= $isAdmin ? ' admin-dashboard-page' : '' ?>">

<div class="dash-shell dash-shell-v2">

  <!-- ============ Sidebar ============ -->
  <aside class="dash-sidebar">
    <div class="dash-brand">
      <div class="mini-pole" aria-hidden="true"></div>
      <span>JEFF'S<br>IMPERIAL</span>
    </div>

    <nav class="dash-nav">
      <?php if ($isAdmin): ?>
        <button class="nav-item active" data-view="overview">Overview</button>
        <button class="nav-item" data-view="appointments">Appointments</button>
        <button class="nav-item" data-view="barbers">Barbers</button>
        <button class="nav-item" data-view="services">Services</button>
        <button class="nav-item" data-view="clients">Clients</button>
        <button class="nav-item" data-view="audit">Transactions</button>
      <?php else: ?>
        <button class="nav-item active" data-view="overview">Overview</button>
        <button class="nav-item" data-view="services">Services</button>
        <button class="nav-item" data-view="book">Book a Cut</button>
        <button class="nav-item" data-view="myappointments">My Appointments</button>
        <button class="nav-item" data-view="profile">Profile</button>
      <?php endif; ?>
    </nav>

    <div class="dash-sidebar-foot">
      <?php if (!$isAdmin): ?>
        <button class="sidebar-book-btn" id="quickBookBtn">Book Appointment</button>
      <?php endif; ?>
      <button class="btn-logout" id="logoutBtn">Sign Out</button>
    </div>
  </aside>

  <!-- ============ Main ============ -->
  <div class="dash-main">
    <header class="dash-topbar">
      <div>
        <p class="topbar-eyebrow"><?= date('l, F j') ?></p>
        <h1 class="topbar-title">Welcome, <span class="accent"><?= h($isAdmin ? 'Admin' : $user['display_name']) ?></span></h1>
      </div>
      <div class="topbar-actions">
        <div class="topbar-member" aria-label="Signed in as <?= h($user['role']) ?>"><?= h($isAdmin ? 'Admin' : 'Client') ?></div>
        <?php if (!$isAdmin): $notificationState = client_notifications($pdo, (int)$user['id']); ?>
          <div class="notification-center">
            <button type="button" class="notification-bell" id="notificationBell" aria-label="Notifications<?= $notificationState['unread'] ? ', ' . (int)$notificationState['unread'] . ' unread' : '' ?>" aria-expanded="false" aria-controls="scheduleNotifications">
              <svg width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M18 8a6 6 0 0 0-12 0c0 7-3 7-3 9h18c0-2-3-2-3-9"/><path d="M10 21h4"/></svg>
              <span id="notificationBadge" class="notification-badge" aria-hidden="true" <?= $notificationState['unread'] ? '' : 'hidden' ?>><?= min(99, (int)$notificationState['unread']) ?></span>
            </button>
            <section class="schedule-notifications notification-dropdown" id="scheduleNotifications" data-token="<?= h($_SESSION['profile_token']) ?>" aria-labelledby="scheduleNotificationsHeading" hidden>
              <div class="panel-head"><h2 id="scheduleNotificationsHeading">Notifications <span id="notificationCount"></span></h2><button type="button" class="mini-btn" id="markNotificationsRead">Mark all read</button></div>
              <p class="schedule-notification-help">Select a message to view your appointment.</p>
              <div id="scheduleNotificationList" aria-live="polite"><p class="empty-note">Checking your booking updates...</p></div>
              <p id="scheduleNotificationError" role="status"></p>
            </section>
          </div>
        <?php endif; ?>
      </div>
    </header>

    <main class="dash-body">


    <?php if ($isAdmin): ?>
      <!-- ===================== ADMIN: OVERVIEW ===================== -->
      <section class="view admin-overview" data-view="overview" data-admin-stats="<?= h(json_encode($stats)) ?>">
        <div class="admin-kpis">
          <article class="admin-kpi"><div class="admin-kpi-heading"><span>Total bookings</span></div><strong><?= (int)$stats['booked_total'] ?></strong><small><b><?= (int)$stats['booked_today'] ?></b> today <i></i> <?= (int)$stats['upcoming_bookings'] ?> upcoming</small></article>
          <article class="admin-kpi"><div class="admin-kpi-heading"><span>Active barbers</span></div><strong><?= (int)$stats['active_barbers'] ?></strong><small><b>On the floor</b><i></i> Service team</small></article>
          <article class="admin-kpi admin-kpi-revenue"><div class="admin-kpi-heading"><span>Today's revenue</span></div><strong><?= money((int)$stats['revenue_today']) ?></strong><small><b><?= h(money((int)$stats['revenue_total'])) ?></b> all-time completed</small></article>
          <article class="admin-kpi"><div class="admin-kpi-heading"><span>Scheduling queue</span></div><strong><?= (int)$stats['pending_total'] ?></strong><small><b><?= (int)$stats['pending_today'] ?></b> scheduled today <i></i> Auto-confirmation</small></article>
        </div>

        <div class="admin-overview-grid">
        <section class="admin-insights panel" aria-labelledby="adminInsightsTitle">
          <div class="admin-insights-heading">
            <div><p class="admin-panel-eyebrow">PERFORMANCE / 07 DAYS</p><h2 id="adminInsightsTitle">Shop activity</h2><p>Bookings and completed revenue by day</p></div>
            <div class="admin-chart-legend" aria-label="Chart legend"><span><i class="legend-bookings"></i>Bookings</span><span><i class="legend-revenue"></i>Revenue</span></div>
          </div>
          <div class="admin-chart" data-weekly-trend="<?= h(json_encode($stats['weekly_trend'])) ?>" role="img" aria-label="Bookings and completed revenue over the last seven days"></div>
          <p class="admin-chart-note">Revenue is based on completed visits.</p>
        </section>

        <section class="admin-schedule panel">
          <div class="admin-schedule-heading"><div><p class="admin-panel-eyebrow">ON THE FLOOR</p><h2>Today's schedule</h2></div><span><?= count($todaysAppointments) ?> visits</span></div>
          <?php if (empty($todaysAppointments)): ?>
            <div class="admin-schedule-empty"><span>—</span><p>It's quiet today.</p><small>New appointments will appear here.</small></div>
          <?php else: ?>
            <div class="appt-list">
              <?php foreach ($todaysAppointments as $a): ?>
                <div class="appt-row">
                  <span class="appt-time"><?= h(prettyTime($a['appointment_time'])) ?></span>
                  <span class="appt-who"><?= h($a['client_name']) ?> <span class="dim">with</span> <?= h($a['barber_name']) ?></span>
                  <span class="appt-service"><?= h($a['service_name']) ?></span>
                  <span class="status-badge status-<?= h($a['status']) ?>"><?= h($STATUS_LABEL[$a['status']] ?? $a['status']) ?></span>
                </div>
              <?php endforeach; ?>
            </div>
          <?php endif; ?>
        </section>
        </div>

        <section class="admin-actions panel">
          <div class="admin-actions-heading"><h2>Quick actions</h2></div>
          <div class="admin-action-grid">
            <button type="button" class="admin-action" data-goto="appointments"><strong>Appointments</strong><b aria-hidden="true">↗</b></button>
            <button type="button" class="admin-action" data-goto="barbers"><strong>Barbers</strong><b aria-hidden="true">↗</b></button>
            <button type="button" class="admin-action" data-goto="services"><strong>Services</strong><b aria-hidden="true">↗</b></button>
            <button type="button" class="admin-action" data-goto="clients"><strong>Clients</strong><b aria-hidden="true">↗</b></button>
            <button type="button" class="admin-action" data-goto="audit"><strong>Transactions</strong><b aria-hidden="true">↗</b></button>
          </div>
        </section>
      </section>

      <!-- ===================== ADMIN: APPOINTMENTS ===================== -->
      <section class="view hidden" data-view="appointments" data-today="<?= date('Y-m-d') ?>">
        <div class="panel">
          <div class="panel-head">
            <h2>All Appointments</h2>
            <div class="filter-row">
              <button class="chip active" data-filter="all">All</button>
              <button class="chip" data-filter="today">Today <span><?= (int)$stats['booked_today'] ?></span></button>
              <button class="chip" data-filter="upcoming">Upcoming <span><?= (int)$stats['upcoming_bookings'] ?></span></button>
              <button class="chip" data-filter="pending">Scheduling</button>
              <button class="chip" data-filter="confirmed">Confirmed</button>
              <button class="chip" data-filter="completed">Completed</button>
            </div>
          </div>
          <div class="table-scroll">
          <table class="dash-table" id="apptTable">
            <thead><tr><th>Client</th><th>Barber</th><th>Service</th><th>Schedule</th><th>Price</th><th>Status</th></tr></thead>
            <tbody>
              <?php foreach ($appointments as $a): ?>
                <tr data-status="<?= h($a['status']) ?>" data-date="<?= h($a['appointment_date']) ?>">
                  <td><?= h($a['client_name']) ?></td>
                  <td><?= h($a['barber_name']) ?></td>
                  <td><?= h($a['service_name']) ?></td>
                  <td class="appointment-schedule"><time datetime="<?= h($a['appointment_date'] . 'T' . $a['appointment_time'] . '+08:00') ?>"><span><?= h(prettyDate($a['appointment_date'])) ?></span><span class="appointment-schedule-time"><?= h(prettyTime($a['appointment_time'])) ?></span></time><span class="appointment-period <?= $a['status'] === 'completed' ? 'is-completed' : ($a['appointment_date'] === date('Y-m-d') ? 'is-today' : ($a['appointment_date'] > date('Y-m-d') ? 'is-upcoming' : 'is-past')) ?>"><?= $a['status'] === 'completed' ? 'Completed' : ($a['appointment_date'] === date('Y-m-d') ? 'Today' : ($a['appointment_date'] > date('Y-m-d') ? 'Upcoming' : 'Past')) ?></span></td>
                  <td><?= money((int)$a['service_price']) ?></td>
                  <td><span class="status-badge status-<?= h($a['status']) ?>"><?= h($STATUS_LABEL[$a['status']] ?? $a['status']) ?></span><?php if ($a['status'] === 'pending'): ?><small class="schedule-queue-note"><?= h($a['schedule_error'] ?: ($a['schedule_due_at'] ? 'Scheduling automatically' : 'Existing pending booking')) ?></small><?php endif; ?></td>
                </tr>
              <?php endforeach; ?>
              <?php if (empty($appointments)): ?>
                <tr><td colspan="6" class="empty-note">No appointments yet.</td></tr>
              <?php endif; ?>
            </tbody>
          </table>
          </div>
        </div>
      </section>

      <!-- ===================== ADMIN: BARBERS ===================== -->
      <section class="view hidden" data-view="barbers">
        <div class="panel">
          <div class="panel-head">
            <h2>Barbers</h2>
            <button class="btn-gold-outline" id="addBarberBtn">+ Add Barber</button>
          </div>
          <div class="card-grid" id="barberGrid" data-token="<?= h($_SESSION['profile_token']) ?>">
            <?php foreach ($barbers as $b): ?>
              <div class="barber-card <?= $b['active'] ? '' : 'is-inactive' ?>" data-id="<?= (int)$b['id'] ?>">
                <?php $barberPhoto = barberPickerPhoto($b); if ($barberPhoto !== ''): ?>
                  <img class="barber-profile-photo" src="<?= h($barberPhoto) ?>" alt="<?= h($b['name']) ?>" loading="lazy" />
                <?php endif; ?>
                <div class="barber-card-top">
                  <h3><?= h($b['name']) ?></h3>
                  <div class="barber-card-actions">
                    <span class="status-badge <?= $b['active'] ? 'status-confirmed' : 'status-cancelled' ?>"><?= $b['active'] ? 'Active' : 'Off floor' ?></span>
                    <button type="button" class="mini-btn barber-edit" aria-label="Edit <?= h($b['name']) ?>" data-id="<?= (int)$b['id'] ?>" data-name="<?= h($b['name']) ?>" data-bio="<?= h($b['bio']) ?>" data-photo="<?= h($barberPhoto) ?>" data-active="<?= $b['active'] ? '1' : '0' ?>">Edit</button>
                  </div>
                </div>
                <p class="barber-bio"><?= h($b['bio']) ?></p>
              </div>
            <?php endforeach; ?>
          </div>
        </div>
      </section>

      <!-- ===================== ADMIN: SERVICES ===================== -->
      <section class="view hidden" data-view="services">
        <div class="panel">
          <div class="panel-head">
            <h2>Services &amp; Pricing</h2>
            <button class="btn-gold-outline" id="addServiceBtn">+ Add Service</button>
          </div>
          <div class="service-category-filter" role="group" aria-label="Filter services by category">
            <span class="service-category-filter-label">Show services for</span>
            <div class="service-category-tabs">
              <?php foreach (['Kids', 'Teenager', 'Adult'] as $filterCategory): ?>
                <button type="button" class="service-category-tab<?= $filterCategory === 'Adult' ? ' is-active' : '' ?>" data-service-category-filter="<?= h($filterCategory) ?>" aria-pressed="<?= $filterCategory === 'Adult' ? 'true' : 'false' ?>"><?= h($filterCategory) ?></button>
              <?php endforeach; ?>
            </div>
            <span class="service-category-filter-hint" id="serviceCategoryFilterHint">Showing Adult services</span>
          </div>
          <div class="table-scroll">
          <table class="dash-table">
            <thead><tr><th>Service</th><th>Category</th><th>Description</th><th>Price</th><th>Duration</th><th>Status</th><th></th></tr></thead>
            <tbody id="serviceTableBody">
              <?php foreach ($services as $s): ?>
                <tr data-id="<?= (int)$s['id'] ?>" data-service-category="<?= h($s['category'] ?? 'Adult') ?>"<?= ($s['category'] ?? 'Adult') !== 'Adult' ? ' hidden' : '' ?>>
                  <?php $visual = serviceVisual($s['name'], $s['image_path'] ?? ''); ?>
                  <td><div class="service-table-name"><img src="<?= h($visual[0]) ?>" alt="" loading="lazy" /><span><?= h($s['name']) ?></span></div></td>
                  <td><?= h($s['category'] ?? 'Adult') ?></td>
                  <td class="dim-cell"><?= h($s['description']) ?></td>
                  <td><?= money((int)$s['price']) ?></td>
                  <td><?= (int)$s['duration_minutes'] ?> min</td>
                  <td><span class="status-badge <?= $s['active'] ? 'status-confirmed' : 'status-cancelled' ?>"><?= $s['active'] ? 'Active' : 'Hidden' ?></span></td>
                  <td class="row-actions">
                    <div class="table-row-actions">
                    <button class="mini-btn service-edit" type="button" data-service="<?= h(json_encode($s, JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_TAG | JSON_HEX_AMP)) ?>">Edit</button>
                    <button class="mini-btn service-toggle" data-id="<?= (int)$s['id'] ?>" data-active="<?= $s['active'] ?>">
                      <?= $s['active'] ? 'Hide' : 'Unhide' ?>
                    </button>
                    <button class="mini-btn mini-btn-danger service-delete" type="button" data-id="<?= (int)$s['id'] ?>" data-name="<?= h($s['name']) ?>">Delete</button>
                    </div>
                  </td>
                </tr>
              <?php endforeach; ?>
            </tbody>
          </table>
          </div>
        </div>
      </section>

      <!-- ===================== ADMIN: CLIENTS ===================== -->
      <section class="view hidden" data-view="clients">
        <div class="panel">
          <h2>Client Roster</h2>
          <div class="table-scroll">
          <table class="dash-table">
            <thead><tr><th>Client</th><th>Username</th><th>Total visits</th><th>Completed</th><th>Last visit</th><th>Member since</th></tr></thead>
            <tbody>
              <?php foreach ($clients as $c): ?>
                <tr>
                  <td><?= h($c['display_name']) ?></td>
                  <td class="dim-cell">@<?= h($c['username']) ?></td>
                  <td><?= (int)$c['total_visits'] ?></td>
                  <td><?= (int)$c['completed_visits'] ?></td>
                  <td><?= $c['last_visit_date'] ? h(prettyDate($c['last_visit_date'])) : '—' ?></td>
                  <td class="dim-cell"><?= h(date('M Y', strtotime($c['created_at']))) ?></td>
                </tr>
              <?php endforeach; ?>
            </tbody>
          </table>
          </div>
        </div>
      </section>

      <?php require __DIR__ . '/transactions-view.php'; ?>

    <?php else: ?>
      <!-- ===================== CLIENT: OVERVIEW ===================== -->
      <section class="view" data-view="overview">
        <div class="card-grid overview-stats">
          <div class="stat-card appointment-stat">
            <div class="stat-card-image" aria-hidden="true"></div>
            <div class="stat-card-inner" id="clientNextAppointment">
              <div class="label">Upcoming appointment</div>
            <?php if ($stats['next_appointment']): $n = $stats['next_appointment']; ?>
              <div class="value" style="font-size:1.3rem;"><?= $n['status'] === 'pending' ? 'Schedule being assigned' : h(prettyDate($n['appointment_date']) . ' · ' . prettyTime($n['appointment_time'])) ?></div>
              <div class="delta"><?= h($n['service_name']) ?> with <?= h($n['barber_name']) ?></div>
            <?php else: ?>
              <div class="value" style="font-size:1.3rem;">None yet</div>
              <div class="delta">Book your next cut below</div>
            <?php endif; ?>
            </div>
          </div>
          <div class="stat-card loyalty-card">
            <div class="label">Loyalty progress</div>
            <div class="value"><?= (int)$stats['loyalty_punches'] ?>/10</div>
            <div class="loyalty-bar"><div class="loyalty-fill" style="width:<?= (int)$stats['loyalty_punches'] * 10 ?>%"></div></div>
            <div class="delta"><?= 10 - (int)$stats['loyalty_punches'] ?> more to a free cut</div>
          </div>
          <div class="stat-card barber-stat">
            <div><div class="label">Favorite barber</div>
            <div class="value" style="font-size:1.3rem;"><?= $stats['favorite_barber'] ? h($stats['favorite_barber']['name']) : '—' ?></div>
            <div class="delta"><?= $stats['favorite_barber'] ? (int)$stats['favorite_barber']['cnt'] . ((int)$stats['favorite_barber']['cnt'] === 1 ? ' booking' : ' bookings') : 'No bookings yet' ?></div></div>
          </div>
        </div>

        <section class="dashboard-hero" aria-label="Book your next visit">
          <div class="dashboard-hero-copy">
            <p class="section-kicker">The JEFF'S IMPERIAL experience</p>
            <h2>Your next great cut<br><span>starts here.</span></h2>
            <p>Explore the menu, choose your barber, and reserve your chair in a few simple steps.</p>
            <button type="button" class="btn-gold" data-goto="book">Find a time</button>
          </div>
          <div class="dashboard-hero-meta">
            <span>EST.</span><strong>2026</strong><small>Classic craft.<br>Modern detail.</small>
          </div>
        </section>

        <section class="shop-actions-wrap" aria-labelledby="shop-actions-title">
          <div class="shop-actions-heading">
            <h2 id="shop-actions-title">Your shortcuts</h2>
            <button type="button" class="text-action" data-goto="services">View service menu</button>
          </div>
          <div class="shop-actions">
            <button type="button" class="shop-action-card" data-goto="book"><span class="action-icon" aria-hidden="true">✦</span><strong>Book a cut</strong><small>Reserve your preferred time</small></button>
            <button type="button" class="shop-action-card" data-goto="myappointments"><span class="action-icon" aria-hidden="true">◷</span><strong>My appointments</strong><small>Review upcoming visits</small></button>
            <button type="button" class="shop-action-card" data-goto="profile"><span class="action-icon" aria-hidden="true">◎</span><strong>My profile</strong><small>Keep your details up to date</small></button>
          </div>
        </section>
      </section>

      <!-- ===================== CLIENT: SERVICES ===================== -->
      <section class="view hidden" data-view="services">
        <div class="section-intro">
          <p class="section-kicker">The service menu</p>
          <h2>Made for your <span>best look.</span></h2>
          <p>Every service is finished with consultation, styling advice, and the attention to detail you deserve.</p>
        </div>
        <?php foreach (['Kids', 'Teenager', 'Adult'] as $serviceCategory): $categoryServices = array_filter($services, static fn($service) => $service['active'] && ($service['category'] ?? 'Adult') === $serviceCategory); if (!$categoryServices) continue; ?>
        <section class="service-category" aria-labelledby="service-category-<?= strtolower($serviceCategory) ?>">
          <div class="service-category-heading"><h3 id="service-category-<?= strtolower($serviceCategory) ?>"><?= h($serviceCategory) ?></h3><p>Choose a haircut and style that suits you.</p></div>
          <div class="service-grid">
          <?php foreach ($categoryServices as $s): $visual = serviceVisual($s['name'], $s['image_path'] ?? ''); ?>
            <article class="service-card" data-service-id="<?= (int)$s['id'] ?>">
              <img class="service-preview-image" data-view-service-image src="<?= h($visual[0]) ?>" alt="<?= h($visual[1]) ?>" loading="lazy" tabindex="0" role="button" aria-label="View <?= h($s['name']) ?> photo full screen" />
              <button type="button" class="service-image-similar" data-similar-service-id="<?= (int)$s['id'] ?>" data-similar-from-booking="false" aria-label="Find haircuts similar to <?= h($s['name']) ?>"><span>Find similar cuts</span></button>
              <div class="service-card-shade"></div>
              <div class="service-card-content">
                <span class="service-duration"><?= (int)$s['duration_minutes'] ?> min</span>
                <h3><?= h($s['name']) ?></h3>
                <p><?= h($s['description']) ?></p>
                <div class="service-card-footer"><strong><?= money((int)$s['price']) ?></strong><button type="button" class="service-book-btn" data-service-id="<?= (int)$s['id'] ?>">Book this</button></div>
              </div>
            </article>
          <?php endforeach; ?>
          </div>
        </section>
        <?php endforeach; ?>
      </section>

      <!-- ===================== CLIENT: BOOK ===================== -->
      <section class="view hidden" data-view="book">
        <div class="panel booking-panel">
          <div class="panel-head booking-heading"><div><p class="section-kicker">Reserve your chair</p><h2>Book a Cut</h2><p class="booking-lead">Pick your preferred date. We’ll find the next available slot and notify you in about 5 seconds.</p></div></div>
          <form id="bookForm" class="book-form">
            <div class="field service-picker-field">
              <label id="servicePickerLabel">Choose your service</label>
              <select id="bookService" required aria-labelledby="servicePickerLabel" class="visually-hidden">
                <option value="" disabled selected>Choose a service</option>
                <?php foreach (['Kids', 'Teenager', 'Adult'] as $serviceCategory): $categoryServices = array_filter($services, static fn($service) => $service['active'] && ($service['category'] ?? 'Adult') === $serviceCategory); if (!$categoryServices) continue; ?>
                  <optgroup label="<?= h($serviceCategory) ?>">
                  <?php foreach ($categoryServices as $s): ?>
                  <option value="<?= (int)$s['id'] ?>"><?= h($s['name']) ?> — <?= money((int)$s['price']) ?> (<?= (int)$s['duration_minutes'] ?> min)</option>
                  <?php endforeach; ?>
                  </optgroup>
                <?php endforeach; ?>
              </select>
              <div class="booking-service-options" role="radiogroup" aria-labelledby="servicePickerLabel">
                <?php foreach (['Kids', 'Teenager', 'Adult'] as $serviceCategory): $categoryServices = array_filter($services, static fn($service) => $service['active'] && ($service['category'] ?? 'Adult') === $serviceCategory); if (!$categoryServices) continue; ?>
                  <div class="booking-service-category" role="presentation"><?= h($serviceCategory) ?></div>
                  <?php foreach ($categoryServices as $s): $visual = serviceVisual($s['name'], $s['image_path'] ?? ''); ?>
                  <div class="booking-service-option" role="radio" aria-checked="false" tabindex="0" data-service-id="<?= (int)$s['id'] ?>">
                    <button type="button" class="booking-service-image-similar" data-view-service-image aria-label="View <?= h($s['name']) ?> photo full screen"><img src="<?= h($visual[0]) ?>" alt="" loading="lazy" /></button>
                    <button type="button" class="booking-similar-link" data-similar-service-id="<?= (int)$s['id'] ?>" data-similar-from-booking="true">Find similar</button>
                    <span><strong><?= h($s['name']) ?></strong><small><?= (int)$s['duration_minutes'] ?> min · <?= money((int)$s['price']) ?></small></span>
                  </div>
                  <?php endforeach; ?>
                <?php endforeach; ?>
              </div>
            </div>
            <div class="form-row">
              <div class="field">
                <label id="barberPickerLabel">Choose your barber</label>
                <input type="hidden" id="bookBarber" name="barber_id" value="">
                <button type="button" class="barber-picker-trigger" id="openBarberPicker" aria-haspopup="dialog" aria-controls="barberPickerDialog" aria-describedby="barberPickerError">
                  <span class="barber-picker-avatar" id="barberPickerPlaceholder" aria-hidden="true"><svg width="28" height="28" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5"><circle cx="12" cy="8" r="4"/><path d="M4 21v-2a8 8 0 0 1 16 0v2"/></svg></span>
                  <img id="selectedBarberPhoto" class="barber-picker-selected-photo" alt="" hidden>
                  <span class="barber-picker-selected-copy"><strong id="selectedBarberName">Meet your barber</strong><span id="selectedBarberBio">Browse the team and choose your chair.</span></span>
                  <span class="barber-picker-change" id="barberPickerAction">Choose <span aria-hidden="true">↗</span></span>
                </button>
                <p id="barberPickerError" class="barber-picker-error" role="alert"></p>
                <dialog id="barberPickerDialog" class="barber-picker-dialog" aria-labelledby="barberPickerTitle">
                  <div class="barber-picker-heading"><div><p class="section-kicker">The JEFF'S IMPERIAL team</p><h2 id="barberPickerTitle">Choose your barber</h2><p>A friendly face for your next visit.</p></div><button type="button" class="barber-picker-close" id="closeBarberPicker" aria-label="Close barber profiles">&times;</button></div>
                  <div class="barber-picker-grid">
                    <?php $availableBarbers = 0; foreach ($barbers as $b): if (!$b['active']) continue; $availableBarbers++; $pickerPhoto = barberPickerPhoto($b); $pickerBio = barberPickerBio($b); ?>
                      <button type="button" class="barber-profile-option" data-barber-id="<?= (int)$b['id'] ?>" data-barber-name="<?= h($b['name']) ?>" data-barber-bio="<?= h($pickerBio) ?>" data-barber-photo="<?= h($pickerPhoto) ?>" aria-pressed="false">
                        <?php if ($pickerPhoto !== ''): ?><img src="<?= h($pickerPhoto) ?>" alt="" class="barber-picker-portrait" loading="lazy"><?php else: ?><span class="barber-picker-portrait barber-picker-monogram" aria-hidden="true"><?= h(mb_substr($b['name'], 0, 1)) ?></span><?php endif; ?>
                        <span class="barber-profile-copy"><strong><?= h($b['name']) ?></strong><span class="barber-profile-description"><?= h($pickerBio) ?></span><span class="barber-profile-select">Select barber <span aria-hidden="true">+</span></span></span>
                      </button>
                    <?php endforeach; ?>
                    <?php if (!$availableBarbers): ?><p class="empty-note">No barbers are available for booking right now.</p><?php endif; ?>
                  </div>
                  <p class="barber-picker-footnote">Illustrative, AI-generated profile photos.</p>
                </dialog>
              </div>
            </div>
            <div class="form-row booking-date-row">
              <div class="field">
                <label for="bookDate">Preferred date</label>
                <input type="hidden" id="bookDate" />
                <div class="booking-calendar-layout">
                  <div class="booking-calendar" id="bookingCalendar" aria-label="Choose an appointment date">
                    <div class="booking-calendar-head"><button type="button" id="calendarPrevious" aria-label="Previous month">‹</button><strong id="calendarMonth" aria-live="polite"></strong><button type="button" id="calendarNext" aria-label="Next month">›</button></div>
                    <div class="booking-calendar-grid booking-calendar-weekdays" aria-hidden="true"><span>Sun</span><span>Mon</span><span>Tue</span><span>Wed</span><span>Thu</span><span>Fri</span><span>Sat</span></div>
                    <div class="booking-calendar-grid" id="calendarDays" role="group" aria-label="Dates"></div>
                    <div class="booking-calendar-legend"><span><i class="calendar-key calendar-key-open"></i> Available</span><span><i class="calendar-key calendar-key-full"></i> Fully booked</span><span><i class="calendar-key calendar-key-closed"></i> Sunday</span><span><i class="calendar-key calendar-key-holiday"></i> Holiday</span></div>
                  </div>
                  <aside class="booking-hours-card" aria-label="Shop opening hours">
                    <p class="booking-hours-kicker">JEFF'S IMPERIAL</p>
                    <h3>Shop Hours</h3>
                    <p class="booking-hours-days">Monday – Saturday</p>
                    <div class="booking-hours-time"><span>8:00 <small>AM</small></span><i aria-hidden="true">to</i><span>6:00 <small>PM</small></span></div>
                    <p class="booking-hours-note">We're open for appointments throughout the day.</p>
                  </aside>
                </div>
                <small class="booking-time-note" id="preferredDateHelp">Choose an available green date. We’ll assign the earliest opening for this barber and service.</small>
                <small class="booking-time-note" id="dateAvailability" role="status" aria-live="polite">Choose a barber and service to see availability.</small>
              </div>
            </div>
            <div class="field">
              <label for="bookNotes">Notes (optional)</label>
              <input type="text" id="bookNotes" placeholder="e.g. keep the sides tight" />
            </div>
            <button type="submit" class="btn-login" id="bookSubmitBtn">
              <span class="spinner"></span><span id="bookSubmitLabel">Request Schedule</span>
            </button>
          </form>
        </div>
      </section>

      <!-- ===================== CLIENT: MY APPOINTMENTS ===================== -->
      <section class="view hidden" data-view="myappointments">
        <div class="panel">
          <h2>My Appointments</h2>
          <?php if (empty($myAppointments)): ?>
            <p class="empty-note">No appointments yet — book your first cut!</p>
          <?php else: ?>
            <div class="table-scroll">
            <table class="dash-table">
              <thead><tr><th>Service</th><th>Barber</th><th>Date</th><th>Time</th><th>Price</th><th>Status</th></tr></thead>
              <tbody>
                <?php foreach (array_reverse($myAppointments) as $a): ?>
                  <tr data-client-appointment="<?= (int)$a['id'] ?>">
                    <td><?= h($a['service_name']) ?></td>
                    <td><?= h($a['barber_name']) ?></td>
                    <td data-schedule-date><?= $a['status'] === 'pending' ? 'Being assigned' : h(prettyDate($a['appointment_date'])) ?></td>
                    <td data-schedule-time><?= $a['status'] === 'pending' ? 'Await notification' : h(prettyTime($a['appointment_time'])) ?></td>
                    <td><?= money((int)$a['service_price']) ?></td>
                    <td><span class="status-badge status-<?= h($a['status']) ?>"><?= h($STATUS_LABEL[$a['status']] ?? $a['status']) ?></span></td>
                  </tr>
                <?php endforeach; ?>
              </tbody>
            </table>
            </div>
          <?php endif; ?>
        </div>
      </section>

      <!-- ===================== CLIENT: PROFILE ===================== -->
      <section class="view hidden" data-view="profile">
        <div class="panel profile-panel" id="clientProfile" data-token="<?= h($_SESSION['profile_token']) ?>">
          <div class="profile-hero">
            <div class="profile-photo-control">
              <button type="button" class="profile-monogram profile-photo-button" id="profilePhotoButton" aria-label="Upload or change profile photo">
                <span id="profileMonogram" <?= $profilePhoto !== '' ? 'hidden' : '' ?>><?= h(mb_strtoupper(mb_substr($user['display_name'], 0, 1))) ?></span>
                <img id="profilePhoto" alt="Your profile photo" <?= $profilePhoto !== '' ? 'src="' . h($profilePhoto) . '"' : 'hidden' ?> />
                <span class="profile-photo-badge" aria-hidden="true">+</span>
              </button>
              <input type="file" id="profilePhotoInput" accept="image/jpeg,image/png,image/webp" hidden>
              <small class="profile-photo-action-label">Change photo</small>
              <span class="profile-photo-limit">JPG, PNG or WebP · 2 MB max</span>
            </div>
            <div><h2 id="profileHeading"><?= h($user['display_name']) ?></h2><p class="profile-handle">@<?= h($user['username']) ?> <span class="tag">CLIENT</span></p></div>
            <button type="button" class="btn-gold-outline" data-goto="book">Book your next cut</button>
          </div>
          <p id="profilePhotoFeedback" class="profile-feedback" role="status" aria-live="polite"></p>
          <div class="profile-insights">
            <div><span class="profile-label">Completed visits</span><strong><?= (int)$stats['loyalty_total'] ?></strong></div>
            <div><span class="profile-label">Favorite barber</span><strong><?= h($stats['favorite_barber']['name'] ?? 'Find your favorite') ?></strong></div>
            <div><span class="profile-label">Next appointment</span><strong><?= $stats['next_appointment'] ? h(prettyDate($stats['next_appointment']['appointment_date']) . ' · ' . prettyTime($stats['next_appointment']['appointment_time'])) : 'No upcoming visit' ?></strong></div>
          </div>
          <div class="profile-visit-summary">
            <div><span class="profile-label">Last completed visit</span>
              <?php if ($lastVisit): ?>
                <strong><?= h(date('M j, Y', strtotime($lastVisit['visit_at']))) ?></strong>
                <p><?= h($lastVisit['service_name']) ?> with <?= h($lastVisit['barber_name']) ?></p>
              <?php else: ?><p>Your first completed visit will appear here.</p><?php endif; ?>
            </div>
            <button type="button" class="btn-gold-outline" id="viewVisitHistory" aria-expanded="false" aria-controls="profileVisitHistory">View history</button>
          </div>
          <div id="profileVisitHistory" class="profile-visit-history" hidden>
            <h3>Visit history</h3>
            <?php if (empty($visitHistory)): ?>
              <p class="empty-note">No completed visits yet. Your records will appear after the shop completes an appointment.</p>
            <?php else: ?>
              <p class="profile-history-note">Completed visits, newest first. Older records without a completion date use the booked date.</p>
              <div class="table-scroll"><table class="dash-table">
                <thead><tr><th>Completed on</th><th>Booked for</th><th>Service</th><th>Barber</th><th>Service price</th></tr></thead>
                <tbody><?php foreach ($visitHistory as $visit): ?>
                  <tr>
                    <td><?= !empty($visit['completed_at']) ? h(date('M j, Y · g:i A', strtotime($visit['completed_at']))) : 'Not recorded' ?></td>
                    <td><?= h(date('M j, Y', strtotime($visit['appointment_date'])) . ' · ' . prettyTime($visit['appointment_time'])) ?></td>
                    <td><?= h($visit['service_name']) ?></td><td><?= h($visit['barber_name']) ?></td><td><?= h(money((int)$visit['service_price'])) ?></td>
                  </tr>
                <?php endforeach; ?></tbody>
              </table></div>
            <?php endif; ?>
          </div>
          <div class="profile-loyalty">
            <div><h3>Your loyalty journey</h3><p><?= (int)$stats['loyalty_punches'] ?> of 10 visits in this cycle. Each completed appointment counts toward your progress.</p></div>
            <div class="profile-punches" aria-label="<?= (int)$stats['loyalty_punches'] ?> of 10 loyalty visits">
              <?php for ($i = 1; $i <= 10; $i++): ?><span class="<?= $i <= $stats['loyalty_punches'] ? 'earned' : '' ?>" aria-hidden="true"><?= $i <= $stats['loyalty_punches'] ? '✓' : $i ?></span><?php endfor; ?>
            </div>
          </div>
          <div class="profile-edit-grid">
            <form class="profile-account-form" data-profile-action="details">
              <h3>Personal details</h3><p>Choose the name your barber sees on your bookings.</p>
              <label for="profileDisplayName">Display name</label><input id="profileDisplayName" name="display_name" value="<?= h($user['display_name']) ?>" minlength="2" maxlength="60" autocomplete="name" required>
              <label for="profileUsername">Username</label><input id="profileUsername" value="<?= h($user['username']) ?>" readonly><small>Your username is your sign-in ID.</small>
              <p class="profile-feedback" role="status" aria-live="polite"></p><button type="submit" class="btn-gold">Save changes</button>
            </form>
            <form class="profile-account-form" data-profile-action="password">
              <h3>Account security</h3><p>Keep your account protected with a strong password.</p>
              <label for="profileCurrentPassword">Current password</label><div class="profile-password-wrap"><input id="profileCurrentPassword" name="current_password" type="password" autocomplete="current-password" required><button type="button" class="profile-password-toggle" data-profile-password="profileCurrentPassword" aria-label="Show password" aria-pressed="false"><svg viewBox="0 0 24 24" width="20" height="20" fill="none" stroke="currentColor" stroke-width="1.7" aria-hidden="true"><path d="M2 12s3.5-7 10-7 10 7 10 7-3.5 7-10 7S2 12 2 12Z"/><circle cx="12" cy="12" r="3"/><path class="eye-slash" d="M3 3l18 18"/></svg></button></div>
              
              
              <label for="profileNewPassword">New password</label><div class="profile-password-wrap"><input aria-describedby="profilePasswordHelp profilePasswordHint" id="profileNewPassword" name="new_password" type="password" minlength="8" maxlength="72" autocomplete="new-password" required><button type="button" class="profile-password-toggle" data-profile-password="profileNewPassword" aria-label="Show password" aria-pressed="false"><svg viewBox="0 0 24 24" width="20" height="20" fill="none" stroke="currentColor" stroke-width="1.7" aria-hidden="true"><path d="M2 12s3.5-7 10-7 10 7 10 7-3.5 7-10 7S2 12 2 12Z"/><circle cx="12" cy="12" r="3"/><path class="eye-slash" d="M3 3l18 18"/></svg></button></div><small id="profilePasswordHelp">8+ characters with uppercase, lowercase and a number.</small><p id="profilePasswordHint" class="profile-password-hint" aria-live="polite"></p>
              <label for="profileConfirmPassword">Confirm new password</label><div class="profile-password-wrap"><input id="profileConfirmPassword" name="confirm_password" type="password" minlength="8" maxlength="72" autocomplete="new-password" required><button type="button" class="profile-password-toggle" data-profile-password="profileConfirmPassword" aria-label="Show password" aria-pressed="false"><svg viewBox="0 0 24 24" width="20" height="20" fill="none" stroke="currentColor" stroke-width="1.7" aria-hidden="true"><path d="M2 12s3.5-7 10-7 10 7 10 7-3.5 7-10 7S2 12 2 12Z"/><circle cx="12" cy="12" r="3"/><path class="eye-slash" d="M3 3l18 18"/></svg></button></div>
              <p class="profile-feedback" role="status" aria-live="polite"></p><button type="submit" class="btn-gold-outline" id="changeProfilePassword">Change password</button>
            </form>
          </div>
        </div>
      </section>
    <?php endif; ?>

    </main>
  </div>
</div>

<div class="mini-toast" id="miniToast"></div>

<script>
  const IS_ADMIN = <?= $isAdmin ? 'true' : 'false' ?>;
  const SERVICE_CATALOG = <?= json_encode($serviceCatalog, JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_AMP | JSON_HEX_QUOT | JSON_UNESCAPED_SLASHES) ?>;
</script>
<script src="js/dashboard.js?v=<?= filemtime(__DIR__ . '/js/dashboard.js') ?>"></script>
<?php if (!$isAdmin): ?><script src="js/barber-picker.js?v=<?= filemtime(__DIR__ . '/js/barber-picker.js') ?>"></script><?php endif; ?>
<?php if (!$isAdmin): ?><script src="js/notifications.js?v=<?= filemtime(__DIR__ . '/js/notifications.js') ?>"></script><?php endif; ?>
</body>
</html>
