<?php
 declare(strict_types=1);
 session_start();
 require_once __DIR__ . '/../db/database.php';
 require_once __DIR__ . '/../db/barber_profiles.php';
 if (!isset($_SESSION['user'])) { header('Location: login.php'); exit; }
 if ($_SESSION['user']['role'] !== 'barber') { header('Location: dashboard.php'); exit; }
 $pdo = get_pdo();
 $barber = active_barber_for_user($pdo, (int) $_SESSION['user']['id']);
 if (!$barber) { unset($_SESSION['user']); header('Location: login.php'); exit; }
 $appointments = array_values(array_filter(
     get_barber_appointments($pdo, (int) $barber['id']),
     static fn(array $appointment): bool => $appointment['status'] !== 'cancelled'
 ));
 $latestAppointments = $appointments;
 usort($latestAppointments, static fn(array $a, array $b): int =>
     strcmp($b['created_at'], $a['created_at']) ?: ((int)$b['id'] <=> (int)$a['id']));
 $today = date('Y-m-d');
 $todayAppointments = array_values(array_filter($appointments, fn($a) => $a['appointment_date'] === $today));
 $dashboardSchedule = array_values(array_filter($appointments, fn($a) => $a['appointment_date'] >= $today && $a['status'] !== 'completed'));
 $pendingCount = count(array_filter($appointments, fn($a) => $a['status'] === 'pending'));
 $completedCount = count(array_filter($appointments, fn($a) => $a['status'] === 'completed'));
 $upcoming = array_values(array_filter($appointments, fn($a) => $a['status'] === 'confirmed' && ($a['appointment_date'] . ' ' . $a['appointment_time']) >= date('Y-m-d H:i')));
 $next = $upcoming[0] ?? null;
 $photo = barberPickerPhoto($barber);
 $_SESSION['barber_action_token'] ??= bin2hex(random_bytes(32));
 $statusLabels = ['pending'=>'Scheduling','confirmed'=>'Confirmed','completed'=>'Completed'];
 function h(string $value): string { return htmlspecialchars($value, ENT_QUOTES, 'UTF-8'); }
 function scheduleDate(string $date): string { return date('F j, Y', strtotime($date)); }
 function scheduleTime(string $time): string { return date('g:i A', strtotime($time)); }
?>
<!DOCTYPE html>
<html lang="en"><head>
<meta charset="UTF-8"><meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Barber Dashboard | JEFF'S IMPERIAL</title>
<link rel="stylesheet" href="css/styleeee.css?v=<?= filemtime(__DIR__ . '/css/styleeee.css') ?>">
</head><body class="dash-page barber-dashboard-page">
<div class="dash-shell dash-shell-v2">
  <aside class="dash-sidebar">
    <div class="dash-brand"><div class="mini-pole" aria-hidden="true"></div><span>JEFF'S<br>IMPERIAL</span></div>
    <nav class="dash-nav" aria-label="Barber dashboard">
      <button type="button" class="nav-item active" data-barber-view="overview" aria-current="page">Overview</button>
      <button type="button" class="nav-item" data-barber-view="appointments">My Appointments</button>
      <button type="button" class="nav-item" data-barber-view="profile">My Profile</button>
    </nav>
    <div class="dash-sidebar-foot"><button type="button" class="btn-logout" id="barberLogout">Sign Out</button><p class="barber-dashboard-feedback" id="barberFeedback" role="status"></p></div>
  </aside>
  <div class="dash-main">
    <header class="dash-topbar barber-welcome-header">
      <div class="barber-welcome-identity">
        <?php if ($photo !== ''): ?><img class="barber-welcome-portrait" src="<?= h($photo) ?>" alt="<?= h($barber['name']) ?> profile portrait" width="120" height="120"><?php else: ?><span class="barber-welcome-portrait barber-welcome-initial" aria-hidden="true"><?= h(mb_substr($barber['name'], 0, 1)) ?></span><?php endif; ?>
        <div><p class="topbar-eyebrow"><?= h(date('l, F j, Y')) ?></p><h1 class="topbar-title">Welcome, <span class="accent"><?= h($barber['name']) ?></span></h1><p class="barber-welcome-subtitle">Your chair. Your schedule. Your day.</p></div>
      </div><div class="topbar-member">Barber</div>
    </header>
    <main class="dash-body" id="barberWorkspace" data-action-token="<?= h($_SESSION['barber_action_token']) ?>">
      <section class="view" data-barber-section="overview">
        <div class="card-grid barber-dashboard-stats">
          <div class="stat-card"><div class="label">Today's appointments</div><div class="value"><?= count($todayAppointments) ?></div><div class="delta"><?= h(date('F j, Y')) ?></div></div>
          <div class="stat-card"><div class="label">Upcoming visits</div><div class="value"><?= count($upcoming) ?></div><div class="delta">Confirmed and on your calendar</div></div>
          <div class="stat-card"><div class="label">Completed visits</div><div class="value"><?= $completedCount ?></div><div class="delta">Your time behind the chair</div></div>
        </div>
        <div class="barber-overview-columns">
          <section class="panel barber-next-visit">
            <div class="barber-next-details">
              <p class="section-kicker">Coming up next</p><h2><?= $next ? h($next['client_name']) : 'A little breathing room' ?></h2>
              <?php if ($next): ?><p class="barber-next-service"><?= h($next['service_name']) ?></p><div class="barber-next-schedule"><span><?= h(scheduleDate($next['appointment_date'])) ?></span><strong><?= h(scheduleTime($next['appointment_time'])) ?></strong></div><span class="status-badge status-confirmed">Confirmed</span>
              <?php else: ?><p class="barber-dashboard-muted">Your next confirmed appointment will appear here.</p><?php endif; ?>
              <button type="button" class="btn-gold-outline barber-view-schedule" data-barber-view="appointments">View my appointments <span aria-hidden="true">↗</span></button>
            </div>
            <?php if ($next): ?><aside class="barber-next-note" aria-label="Client note"><p class="section-kicker">Client note</p><?php if (trim((string)($next['notes'] ?? '')) !== ''): ?><p><?= nl2br(h((string)$next['notes'])) ?></p><?php else: ?><p class="barber-next-note-empty">No note provided for this appointment.</p><?php endif; ?></aside><?php endif; ?>
          </section>
          <section class="panel">
            <div class="panel-head"><h2>Upcoming schedule</h2><span class="tag"><?= count($dashboardSchedule) ?> visits</span></div>
            <?php if (!$dashboardSchedule): ?><div class="barber-dashboard-empty"><span aria-hidden="true">◷</span><p>No upcoming appointments scheduled.</p></div>
            <?php else: ?><div class="barber-today-list"><?php foreach (array_slice($dashboardSchedule, 0, 6) as $appointment): ?><div class="barber-today-row"><time><?= h(scheduleDate($appointment['appointment_date'])) ?><small><?= h(scheduleTime($appointment['appointment_time'])) ?></small></time><div><strong><?= h($appointment['client_name']) ?></strong><small><?= h($appointment['service_name']) ?></small></div><span class="status-badge status-<?= h($appointment['status']) ?>"><?= h($statusLabels[$appointment['status']]) ?></span></div><?php endforeach; ?></div><?php endif; ?>
          </section>
        </div>
      </section>
      <section class="view hidden" data-barber-section="appointments">
        <div class="panel">
          <div class="panel-head"><div><h2>My Appointments</h2><p class="barber-dashboard-muted">Mark a confirmed visit complete after its scheduled start time, once the haircut is finished.</p></div><label class="barber-filter-label" for="barberStatusFilter">Status<select id="barberStatusFilter"><option value="all">All appointments</option><?php foreach ($statusLabels as $value=>$label): ?><option value="<?= h($value) ?>"><?= h($label) ?></option><?php endforeach; ?></select></label></div>
          <p id="barberCompletionFeedback" class="barber-completion-feedback" role="status" aria-live="polite"></p><div class="table-scroll"><table class="dash-table barber-appointments-table">
            <thead><tr><th scope="col">Client</th><th scope="col">Service</th><th scope="col">Schedule</th><th scope="col">Client note</th><th scope="col">Status</th><th scope="col">Action</th></tr></thead>
            <tbody><?php foreach ($latestAppointments as $appointment): ?><tr data-booking-status="<?= h($appointment['status']) ?>"><td><?= h($appointment['client_name']) ?></td><td><?= h($appointment['service_name']) ?></td><td class="appointment-schedule"><time datetime="<?= h($appointment['appointment_date'] . 'T' . $appointment['appointment_time'] . '+08:00') ?>"><span><?= h(scheduleDate($appointment['appointment_date'])) ?></span><span class="appointment-schedule-time"><?= h(scheduleTime($appointment['appointment_time'])) ?></span></time></td><td><?= trim((string)($appointment['notes'] ?? '')) !== '' ? nl2br(h((string)$appointment['notes'])) : '<span class="barber-dashboard-muted">No note</span>' ?></td><td><span class="status-badge status-<?= h($appointment['status']) ?>"><?= h($statusLabels[$appointment['status']]) ?></span></td><td><?php if ($appointment['status'] === 'confirmed' && ($appointment['appointment_date'] . ' ' . $appointment['appointment_time']) <= date('Y-m-d H:i')): ?><button type="button" class="mini-btn barber-complete-btn" data-complete-appointment="<?= (int)$appointment['id'] ?>" data-client-name="<?= h($appointment['client_name']) ?>">Mark complete</button><?php elseif ($appointment['status'] === 'confirmed'): ?><span class="barber-dashboard-muted">Available at scheduled time</span><?php else: ?><span class="barber-dashboard-muted">&mdash;</span><?php endif; ?></td></tr><?php endforeach; ?>
            <tr id="barberAppointmentsEmpty" <?= $appointments ? 'hidden' : '' ?>><td colspan="6" class="empty-note">No appointments to show.</td></tr></tbody>
          </table></div>
          <?php if ($pendingCount): ?><p class="barber-dashboard-muted"><?= $pendingCount ?> booking request<?= $pendingCount===1 ? '' : 's' ?> being scheduled automatically.</p><?php endif; ?>
        </div>
      </section>
      <section class="view hidden" data-barber-section="profile">
        <div class="panel barber-personal-profile">
          <?php if ($photo !== ''): ?><img class="barber-profile-large" src="<?= h($photo) ?>" alt="<?= h($barber['name']) ?> profile portrait" loading="lazy"><?php endif; ?>
          <div><p class="section-kicker">Your profile</p><h2><?= h($barber['name']) ?></h2><p class="barber-profile-about"><?= h(barberPickerBio($barber)) ?></p><dl class="barber-account-details"><div><dt>Username</dt><dd><?= h($_SESSION['user']['username']) ?></dd></div><div><dt>Account</dt><dd>Barber</dd></div><div><dt>Status</dt><dd><span class="status-badge status-confirmed">Active</span></dd></div></dl><p class="barber-dashboard-muted">Contact the shop administrator for profile changes.</p><small class="barber-portrait-note">Illustrative profile portrait.</small></div>
        </div>
      </section>
    </main>
  </div>
</div>
<script src="https://cdn.jsdelivr.net/npm/sweetalert2@11"></script>
<script src="js/barber-dashboard.js?v=<?= filemtime(__DIR__ . '/js/barber-dashboard.js') ?>"></script>
</body></html>
