<?php
require __DIR__ . '/../includes/auth.php';
require_admin();
refresh_overdue();

$date = $_GET['date'] ?? date('Y-m-d');
if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $date)) {
    $date = date('Y-m-d');
}

$holds = "'" . implode("','", ACTIVE_HOLD_STATUSES) . "'";
$st = $pdo->prepare("
    SELECT r.*, c.brand, c.model, u.name AS borrower_name, u.phone AS borrower_phone
    FROM rentals r
    JOIN cameras c ON c.id = r.camera_id
    JOIN users u ON u.id = r.user_id
    WHERE r.status IN ($holds, 'returned')
      AND r.start_date <= ? AND r.end_date >= ?
    ORDER BY r.pickup_time ASC, r.id ASC
");
$st->execute([$date, $date]);
$dayRentals = $st->fetchAll();

$prevDate = date('Y-m-d', strtotime($date . ' -1 day'));
$nextDate = date('Y-m-d', strtotime($date . ' +1 day'));

$pageTitle = 'Admin — Schedule Calendar';
require __DIR__ . '/../includes/header.php';
?>
<?php $adminTitle = 'Schedule Calendar'; require __DIR__ . '/../includes/admin-nav.php'; ?>

<form method="get" class="panel form" style="margin-bottom:20px;">
  <div class="two">
    <label>Select date
      <input type="date" name="date" value="<?= e($date) ?>" onchange="this.form.submit()">
    </label>
    <label>Quick jump
      <div class="actions">
        <a class="btn small ghost" href="?date=<?= e($prevDate) ?>">← <?= e($prevDate) ?></a>
        <a class="btn small ghost" href="?date=<?= date('Y-m-d') ?>">Today</a>
        <a class="btn small ghost" href="?date=<?= e($nextDate) ?>"><?= e($nextDate) ?> →</a>
      </div>
    </label>
  </div>
</form>

<h2>Schedule for <?= e(date('l, F j, Y', strtotime($date))) ?> (<?= count($dayRentals) ?>)</h2>

<?php if (!$dayRentals): ?>
  <div class="empty">
    <strong>No scheduled rentals on this date</strong>
    <p>Pickups, active bookings, and returns for this day will show up here.</p>
  </div>
<?php else: ?>
  <table class="table stack">
    <thead>
      <tr>
        <th>Pickup</th>
        <th>Camera</th>
        <th>Borrower</th>
        <th>Rental window</th>
        <th>Qty</th>
        <th>Status</th>
      </tr>
    </thead>
    <tbody>
      <?php foreach ($dayRentals as $r):
          $isPickupDay = ($r['start_date'] === $date);
          $isReturnDay = ($r['end_date'] === $date);
      ?>
        <tr>
          <td data-label="Pickup">
            <?= e(date('g:i A', strtotime($r['pickup_time']))) ?>
            <?php if ($isPickupDay): ?><br><span class="status approved">Pickup</span><?php endif; ?>
            <?php if ($isReturnDay): ?><br><span class="status pending">Return due</span><?php endif; ?>
          </td>
          <td data-label="Camera"><?= e($r['brand'] . ' ' . $r['model']) ?></td>
          <td data-label="Borrower">
            <?= e($r['borrower_name']) ?>
            <?php if (!empty($r['borrower_phone'])): ?><br><small><?= e($r['borrower_phone']) ?></small><?php endif; ?>
          </td>
          <td data-label="Window"><?= e($r['start_date'] . ' → ' . $r['end_date']) ?></td>
          <td data-label="Qty"><?= (int)$r['qty'] ?></td>
          <td data-label="Status"><span class="status <?= e($r['status']) ?>"><?= e(status_label($r['status'])) ?></span></td>
        </tr>
      <?php endforeach; ?>
    </tbody>
  </table>
<?php endif; ?>

<?php require __DIR__ . '/../includes/footer.php'; ?>