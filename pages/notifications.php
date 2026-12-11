<?php
require __DIR__ . '/../includes/auth.php';
require_login();

$uid = (int)current_user()['id'];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    check_csrf();
    $action = $_POST['action'] ?? '';
    if ($action === 'mark_all') {
        $pdo->prepare('UPDATE notifications SET is_read = 1 WHERE user_id = ? AND is_read = 0')->execute([$uid]);
        flash('All notifications marked as read.');
    } elseif ($action === 'mark_read') {
        $nid = (int)($_POST['id'] ?? 0);
        $pdo->prepare('UPDATE notifications SET is_read = 1 WHERE id = ? AND user_id = ?')->execute([$nid, $uid]);
    }
    header('Location: ' . base_url('pages/notifications.php'));
    exit;
}

$filter = ($_GET['filter'] ?? 'all') === 'unread' ? 'unread' : 'all';
$sql = 'SELECT id, type, title, body, link, is_read, created_at FROM notifications WHERE user_id = ?';
if ($filter === 'unread') {
    $sql .= ' AND is_read = 0';
}
$sql .= ' ORDER BY created_at DESC, id DESC LIMIT 100';
$st = $pdo->prepare($sql);
$st->execute([$uid]);
$items = $st->fetchAll();

$unreadCountSt = $pdo->prepare('SELECT COUNT(*) FROM notifications WHERE user_id = ? AND is_read = 0');
$unreadCountSt->execute([$uid]);
$unreadCount = (int)$unreadCountSt->fetchColumn();

$pageTitle = 'Notifications';
require __DIR__ . '/../includes/header.php';
?>
<div class="admin-head">
  <div>
    <span class="eyebrow">Alerts</span>
    <h1>Notifications</h1>
  </div>
  <?php if ($unreadCount > 0): ?>
    <form method="post">
      <input type="hidden" name="csrf" value="<?= csrf_token() ?>">
      <input type="hidden" name="action" value="mark_all">
      <button class="btn small ghost">Mark all as read (<?= $unreadCount ?>)</button>
    </form>
  <?php endif; ?>
</div>

<?php if ($f = flash()): ?>
  <p class="<?= $f[0] === 'error' ? 'alert' : 'success' ?>" role="<?= $f[0] === 'error' ? 'alert' : 'status' ?>"><?= e($f[1]) ?></p>
<?php endif; ?>

<div class="chips seg">
  <a class="<?= $filter === 'all' ? 'on' : '' ?>" href="<?= base_url('pages/notifications.php') ?>">All</a>
  <a class="<?= $filter === 'unread' ? 'on' : '' ?>" href="<?= base_url('pages/notifications.php?filter=unread') ?>">Unread <b><?= $unreadCount ?></b></a>
</div>

<?php if (!$items): ?>
  <div class="empty">
    <strong>No notifications here</strong>
    <p>Updates on bookings, returns, ID verification, and messages will appear here.</p>
  </div>
<?php else: ?>
  <div class="form">
    <?php foreach ($items as $n): ?>
      <div class="panel">
        <div class="row">
          <div>
            <span class="tag"><?= e(str_replace('_', ' ', $n['type'])) ?></span>
            <?php if (!(int)$n['is_read']): ?>
              <span class="status pending">Unread</span>
            <?php endif; ?>
            <h3 style="margin-top:6px;"><?= e($n['title']) ?></h3>
          </div>
          <small class="fine"><?= e(date('M j, Y g:i A', strtotime($n['created_at']))) ?></small>
        </div>
        <p class="muted" style="margin-top:8px;"><?= e($n['body']) ?></p>
        <div class="actions" style="margin-top:12px;">
          <?php if (!empty($n['link'])): ?>
            <a class="btn small" href="<?= e(base_url(ltrim($n['link'], '/'))) ?>">Open</a>
          <?php endif; ?>
          <?php if (!(int)$n['is_read']): ?>
            <form method="post">
              <input type="hidden" name="csrf" value="<?= csrf_token() ?>">
              <input type="hidden" name="action" value="mark_read">
              <input type="hidden" name="id" value="<?= (int)$n['id'] ?>">
              <button class="btn small ghost">Mark read</button>
            </form>
          <?php endif; ?>
        </div>
      </div>
    <?php endforeach; ?>
  </div>
<?php endif; ?>

<?php require __DIR__ . '/../includes/footer.php'; ?>