<?php
if (!isset($isAdmin) || !$isAdmin) { http_response_code(403); exit; }

// Format saved event snapshots, so later booking edits cannot rewrite history.
function activity_booking_fields(string $details): ?array {
    if (!preg_match('/^Booking #(\d+): (.*?) \/ (.*?) \/ PHP (\d+) \/ barber: (.*?) \/ (\d{4}-\d{2}-\d{2}) (\d{2}:\d{2}) \/ (?:recorded status|status): ([a-z]+)/s', $details, $match)) return null;
    $client = preg_replace('/ \(@[^)]*\)$/', '', $match[2]);
    return ['reference' => '#' . $match[1], 'client' => $client, 'service' => $match[3],
        'amount' => 'PHP ' . number_format((int)$match[4]), 'barber' => $match[5],
        'schedule' => date('M j, Y', strtotime($match[6])) . ' · ' . date('g:i A', strtotime($match[7])), 'status' => $match[8]];
}
?>
<section class="view hidden" data-view="audit" id="transactionsView">
  <div class="panel">
    <div class="activity-heading"><div><h2>Transactions</h2><p>Website activity &middot; Manila time</p></div></div>
    <form method="get" class="activity-filters">
      <input type="hidden" name="view" value="audit">
      <label>Search<input type="search" name="search" value="<?= h($activitySearch) ?>" placeholder="Name, service, barber or booking number"></label>
      <label>Barber<select name="barber_id"><option value="">All barbers</option><?php foreach ($barbers as $barberOption): ?><option value="<?= (int)$barberOption['id'] ?>" <?= $activityBarberId === (int)$barberOption['id'] ? 'selected' : '' ?>><?= h($barberOption['name']) ?></option><?php endforeach; ?></select></label>
      <label>Category<select name="category"><option value="">All activity</option><?php foreach (['Bookings','Barbers','Services','Accounts','Access'] as $category): ?><option value="<?= h($category) ?>" <?= $activityCategory === $category ? 'selected' : '' ?>><?= h($category) ?></option><?php endforeach; ?></select></label>
      <button type="submit">Apply</button><a class="activity-refresh" href="?view=audit" aria-label="Reset filters and refresh transactions" title="Reset filters and refresh"><svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M20 7v5h-5"/><path d="M19.1 12a7.2 7.2 0 1 0-1.7 5M20 12l-3-5"/></svg></a>
    </form>
    <div class="activity-table-wrap"><table class="activity-table">
      <thead><tr><th scope="col">Date &amp; time</th><th scope="col">Performed by</th><th scope="col">Activity</th><th scope="col">Summary</th></tr></thead>
      <tbody><?php foreach ($activity['rows'] as $row):
        $booking = $row['category'] === 'Bookings' ? activity_booking_fields($row['details']) : null;
        $timestamp = (new DateTimeImmutable($row['created_at'], new DateTimeZone('UTC')))->setTimezone(new DateTimeZone('Asia/Manila'));
        $actorName = preg_replace('/ \(@.*\)$/s', '', $row['actor']);
        $actorMeta = $actorName !== $row['actor'] ? substr($row['actor'], strlen($actorName) + 2, -1) : '';
      ?><tr>
        <td><time datetime="<?= h($timestamp->format(DateTimeInterface::ATOM)) ?>"><?= h($timestamp->format('M j, Y')) ?><small><?= h($timestamp->format('g:i A')) ?></small></time></td>
        <td><span class="activity-actor"><?= h($actorName) ?></span><?php if ($actorMeta): ?><small><?= h($actorMeta) ?></small><?php endif; ?></td>
        <td><span class="activity-category"><?= h($row['category']) ?></span><small><?= h($row['action']) ?></small></td>
        <td>
          <?php if ($booking): ?>
            <div class="activity-booking-title"><strong>Booking <?= h($booking['reference']) ?></strong><span class="activity-status activity-status-<?= h($booking['status']) ?>"><?= h(ucfirst($booking['status'])) ?></span></div>
            <table class="activity-detail-table" aria-label="Booking <?= h($booking['reference']) ?> details"><tbody>
              <tr><th scope="col">Client</th><th scope="col">Service</th><th scope="col">Barber</th></tr>
              <tr><td><?= h($booking['client']) ?></td><td><?= h($booking['service']) ?></td><td><?= h($booking['barber']) ?></td></tr>
              <tr><th scope="col">Schedule</th><th scope="col">Amount</th><th scope="col">Reference</th></tr>
              <tr><td><?= h($booking['schedule']) ?></td><td><?= h($booking['amount']) ?></td><td><?= h($booking['reference']) ?></td></tr>
            </tbody></table>
          <?php else: ?>
            <?php $summaryParts = explode(' / ', $row['details']); ?>
            <div class="activity-short-summary"><?= h(array_shift($summaryParts)) ?></div>
            <?php if ($summaryParts): ?><div class="activity-summary-tags"><?php foreach ($summaryParts as $part): ?><span><?= h($part) ?></span><?php endforeach; ?></div><?php endif; ?>
          <?php endif; ?>
          <details class="activity-full-details"><summary>Full record</summary><p><?= h($row['details']) ?></p></details>
        </td>
      </tr><?php endforeach; ?>
      <?php if (!$activity['rows']): ?><tr><td colspan="4">No activity matches these filters.</td></tr><?php endif; ?>
      </tbody></table></div>
    <nav class="activity-pagination" aria-label="Activity pages">
      <?php if ($activity['page'] > 1): ?><a href="?<?= h(http_build_query(['view'=>'audit','category'=>$activityCategory,'search'=>$activitySearch,'barber_id'=>$activityBarberId ?: '','activity_page'=>$activity['page']-1])) ?>">&larr; Previous</a><?php endif; ?>
      <span>Page <?= $activity['page'] ?> of <?= $activity['pages'] ?> &middot; 25 per page</span>
      <?php if ($activity['page'] < $activity['pages']): ?><a href="?<?= h(http_build_query(['view'=>'audit','category'=>$activityCategory,'search'=>$activitySearch,'barber_id'=>$activityBarberId ?: '','activity_page'=>$activity['page']+1])) ?>">Next &rarr;</a><?php endif; ?>
    </nav>
  </div>
</section>
