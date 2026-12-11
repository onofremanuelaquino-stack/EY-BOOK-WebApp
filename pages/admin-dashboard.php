<?php
require __DIR__ . '/../includes/auth.php';
require_admin();
refresh_overdue();

$uid = (int)current_user()['id'];
$today = date('Y-m-d');

$pendingRentals = (int)$pdo->query("SELECT COUNT(*) FROM rentals WHERE status = 'pending'")->fetchColumn();
$activeRentals  = (int)$pdo->query("SELECT COUNT(*) FROM rentals WHERE status IN ('approved','out','return_requested')")->fetchColumn();
$overdueRentals = (int)$pdo->query("SELECT COUNT(*) FROM rentals WHERE status = 'overdue'")->fetchColumn();
$todayPickups   = (int)$pdo->prepare("SELECT COUNT(*) FROM rentals WHERE start_date = ? AND status IN ('pending','approved')")->execute([$today]) ? $pdo->prepare("SELECT COUNT(*) FROM rentals WHERE start_date = ? AND status IN ('pending','approved')")->fetchColumn() : 0;

$pSt = $pdo->prepare("SELECT COUNT(*) FROM rentals WHERE start_date = ? AND status IN ('pending','approved')");
$pSt->execute([$today]);
$todayPickups = (int)$pSt->fetchColumn();

$rSt = $pdo->prepare("SELECT COUNT(*) FROM rentals WHERE end_date = ? AND status IN ('out','overdue','return_requested')");
$rSt->execute([$today]);
$todayReturns = (int)$rSt->fetchColumn();

$pendingIds = (int)$pdo->query("SELECT COUNT(*) FROM users WHERE id_status = 'pending'")->fetchColumn();

$nSt = $pdo->prepare("SELECT id, type, title, body, link, is_read, created_at FROM notifications WHERE user_id = ? ORDER BY created_at DESC, id DESC LIMIT 8");
$nSt->execute([$uid]);
$alerts = $nSt->fetchAll();

$pageTitle = 'Admin — Dashboard';
require __DIR__ . '/../includes/header.php';
?>
<?php $adminTitle = 'Dashboard'; require __DIR__ . '/../includes/admin-nav.php'; ?>

<div class="stats">
  <div class="<?= $pendingRentals > 0 ? 'attn' : '' ?>">
    <strong><?= $pendingRentals ?></strong>
    <span>Pending requests</span>
  </div>
  <div class="<?= $overdueRentals > 0 ? 'attn' : '' ?>">
    <strong><?= $overdueRentals ?></strong>
    <span>Overdue gear</span>
  </div>
  <div>
    <strong><?= $activeRentals ?></strong>
    <span>Active rentals</span>
  </div>
  <div>
    <strong><?= $todayPickups ?> / <?= $todayReturns ?></strong>
    <span>Today pickups / returns</span>
  </div>
  <div class="<?= $pendingIds > 0 ? 'attn' : '' ?>">
    <strong><?= $pendingIds ?></strong>
    <span>IDs waiting verification</span>
  </div>
</div>

<div class="admin-grid">
  <div class="panel">
    <h2>Quick actions</h2>
    <div class="form" style="margin-top:12px;">
      <a class="btn block" href="<?= base_url('pages/admin.php?show=pending') ?>">Review pending rentals</a>
      <a class="btn ghost block" href="<?= base_url('pages/admin.php?show=overdue') ?>">Mark returned / overdue gear</a>
      <a class="btn ghost block" href="<?= base_url('pages/admin-ids.php') ?>">Verify customer IDs</a>
      <a class="btn ghost block" href="<?= base_url('pages/admin-cameras.php') ?>">Manage cameras &amp; rates</a>
      <a class="btn ghost block" href="<?= base_url('pages/admin-calendar.php') ?>">Open schedule calendar</a>
      <a class="btn ghost block" href="<?= base_url('pages/messages.php') ?>">Open messages</a>
    </div>
  </div>

  <div class="panel">
    <div class="row" style="margin-bottom:12px;">
      <h2 style="margin:0;">Recent system alerts</h2>
      <a class="btn small ghost" href="<?= base_url('pages/notifications.php') ?>">View all</a>
    </div>
    <?php if (!$alerts): ?>
      <p class="fine">No recent alerts.</p>
    <?php else: ?>
      <div class="form">
        <?php foreach ($alerts as $a): ?>
          <div class="panel" style="padding:14px;">
            <div class="row">
              <strong><?= e($a['title']) ?> <?= !(int)$a['is_read'] ? '<span class="status pending">Unread</span>' : '' ?></strong>
              <small class="fine"><?= e(date('M j g:i A', strtotime($a['created_at']))) ?></small>
            </div>
            <p class="fine" style="margin:6px 0 8px;"><?= e($a['body']) ?></p>
            <?php if (!empty($a['link'])): ?>
              <a class="btn small" href="<?= e(base_url(ltrim($a['link'], '/'))) ?>">Go</a>
            <?php endif; ?>
          </div>
        <?php endforeach; ?>
      </div>
    <?php endif; ?>
  </div>
</div>

<?php require __DIR__ . '/../includes/footer.php'; ?>