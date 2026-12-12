<?php
require __DIR__ . '/../includes/auth.php';
require_login();

$cams = $pdo->query("SELECT id, brand, model, category, stock FROM cameras WHERE COALESCE(is_active, 1) = 1 ORDER BY brand, model")->fetchAll();
$camId = (int)($_GET['camera_id'] ?? ($cams[0]['id'] ?? 0));
$selectedCam = null;
foreach ($cams as $c) {
    if ((int)$c['id'] === $camId) { $selectedCam = $c; break; }
}
if (!$selectedCam && $cams) {
    $selectedCam = $cams[0];
    $camId = (int)$selectedCam['id'];
}

$ym = $_GET['ym'] ?? date('Y-m');
if (!preg_match('/^\d{4}-(0[1-9]|1[0-2])$/', $ym)) {
    $ym = date('Y-m');
}
$firstDay = new DateTime($ym . '-01');
$lastDay  = clone $firstDay;
$lastDay->modify('last day of this month');
$prevYm = (clone $firstDay)->modify('-1 month')->format('Y-m');
$nextYm = (clone $firstDay)->modify('+1 month')->format('Y-m');

$booked = $selectedCam
    ? booked_per_day($pdo, $camId, $firstDay->format('Y-m-d'), $lastDay->format('Y-m-d'))
    : [];

$pageTitle = 'Availability Calendar';
require __DIR__ . '/../includes/header.php';
?>
<a class="back" href="<?= base_url('index.php') ?>">← All gear</a>
<div class="admin-head">
  <div>
    <span class="eyebrow">Real-time availability</span>
    <h1>Availability Calendar</h1>
  </div>
</div>

<form method="get" class="panel form" style="margin-bottom:18px;">
  <div class="two">
    <label>Camera
      <select name="camera_id" onchange="this.form.submit()">
        <?php foreach ($cams as $c): ?>
          <option value="<?= (int)$c['id'] ?>" <?= (int)$c['id'] === $camId ? 'selected' : '' ?>>
            <?= e($c['brand'] . ' ' . $c['model']) ?> (<?= (int)$c['stock'] ?> unit<?= (int)$c['stock'] === 1 ? '' : 's' ?>)
          </option>
        <?php endforeach; ?>
      </select>
    </label>
    <label>Month — <?= e($firstDay->format('F Y')) ?>
      <div class="actions">
        <a class="btn small ghost" href="?camera_id=<?= $camId ?>&amp;ym=<?= e($prevYm) ?>">← Prev</a>
        <a class="btn small ghost" href="?camera_id=<?= $camId ?>&amp;ym=<?= date('Y-m') ?>">Today</a>
        <a class="btn small ghost" href="?camera_id=<?= $camId ?>&amp;ym=<?= e($nextYm) ?>">Next →</a>
      </div>
    </label>
  </div>
</form>

<?php if (!$selectedCam): ?>
  <div class="empty"><strong>No cameras available</strong></div>
<?php else: ?>
  <div class="cal-wrap">
    <div class="cal-weekdays" aria-hidden="true">
      <div>Sun</div><div>Mon</div><div>Tue</div><div>Wed</div><div>Thu</div><div>Fri</div><div>Sat</div>
    </div>
    <div class="cal-grid">
      <?php
      $startWeekday = (int)$firstDay->format('w');
      $daysInMonth  = (int)$firstDay->format('t');
      $stock        = (int)$selectedCam['stock'];
      $todayStr     = date('Y-m-d');

      for ($i = 0; $i < $startWeekday; $i++): ?>
        <div class="cal-cell is-empty" aria-hidden="true"></div>
      <?php endfor;

      for ($dayNum = 1; $dayNum <= $daysInMonth; $dayNum++):
          $dateStr = sprintf('%s-%02d', $ym, $dayNum);
          $used    = (int)($booked[$dateStr] ?? 0);
          $free    = max(0, $stock - $used);
          $isPast  = $dateStr < $todayStr;
          $cls     = 'cal-cell';
          if ($dateStr === $todayStr) $cls .= ' is-today';
          if ($isPast) $cls .= ' is-past';
          elseif ($free === 0) $cls .= ' is-full';
          else $cls .= ' is-free';
      ?>
        <div class="<?= $cls ?>">
          <strong><?= $dayNum ?></strong>
          <?php if ($isPast): ?>
            <span class="fine">—</span>
          <?php elseif ($free === 0): ?>
            <span class="cal-pill full">Full</span>
          <?php else: ?>
            <span class="cal-pill free"><?= $free ?> free</span>
          <?php endif; ?>
        </div>
      <?php endfor; ?>
    </div>
  </div>
  <div style="margin-top:16px;">
    <a class="btn block" href="<?= base_url('pages/camera.php?id=' . $camId) ?>">Book <?= e($selectedCam['brand'] . ' ' . $selectedCam['model']) ?></a>
  </div>
<?php endif; ?>

<?php require __DIR__ . '/../includes/footer.php'; ?>