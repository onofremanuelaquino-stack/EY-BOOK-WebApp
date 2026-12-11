<?php
require __DIR__ . '/../includes/auth.php';
require_login();
refresh_overdue();
$uid = (int)current_user()['id'];

$TABS = [
    'active'    => ['Active',    ['pending', 'approved', 'out', 'overdue', 'return_requested']],
    'completed' => ['Completed', ['returned']],
    'cancelled' => ['Cancelled', ['cancelled', 'rejected']],
];
$tab = isset($TABS[$_GET['tab'] ?? '']) ? $_GET['tab'] : 'active';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    check_csrf();
    $id     = (int)($_POST['id'] ?? 0);
    $action = $_POST['action'] ?? 'cancel';
    $now    = date('Y-m-d H:i:s');
    $back   = 'pages/my-rentals.php?tab=' . urlencode($_POST['tab'] ?? 'active');

    $st = $pdo->prepare('SELECT r.*, c.brand, c.model FROM rentals r JOIN cameras c ON c.id = r.camera_id WHERE r.id = ? AND r.user_id = ?');
    $st->execute([$id, $uid]);
    $r = $st->fetch();                                   // only the customer's own rentals
    $what = $r ? $r['brand'] . ' ' . $r['model'] : '';

    if (!$r) {
        flash('Rental not found.', 'error');

    } elseif ($action === 'cancel') {                    // only while still pending
        $up = $pdo->prepare("UPDATE rentals SET status = 'cancelled' WHERE id = ? AND user_id = ? AND status = 'pending'");
        $up->execute([$id, $uid]);
        if ($up->rowCount()) { notify_admins('rental_cancelled', 'REQUEST CANCELLED', current_user()['name'] . ' cancelled the request for ' . $what . '.', 'pages/admin.php'); flash('Request cancelled.'); }
        else flash('Only pending requests can be cancelled.', 'error');

    } elseif ($action === 'return') {                    // "Mark camera as returned": waits for admin inspection
        $up = $pdo->prepare("UPDATE rentals SET status = 'return_requested', return_requested_at = ? WHERE id = ? AND user_id = ? AND status IN ('out','overdue')");
        $up->execute([$now, $id, $uid]);
        if ($up->rowCount()) {
            notify_admins('return_requested', 'RETURN TO CONFIRM', current_user()['name'] . ' marked ' . $what . ' as returned. Please inspect it.', 'pages/admin.php?show=return_requested');
            flash('Marked as returned. Please hand the camera to the owner for inspection.');
        } else flash('That rental is not out right now.', 'error');

    } elseif ($action === 'extend') {                    // +25/hr, only while the rental is running and not yet late
        $hours = (int)($_POST['hours'] ?? 0);
        $hourAddon = $pdo->query("SELECT id, price FROM addons WHERE price_type = 'per_hour' AND is_active = 1 ORDER BY id LIMIT 1")->fetch();
        if ($hours < 1 || $hours > 12 || !$hourAddon) {
            flash('Choose 1 to 12 extra hours.', 'error');
        } else {
            $pdo->beginTransaction();
            $lock = $pdo->prepare("SELECT return_by, status FROM rentals WHERE id = ? AND user_id = ? FOR UPDATE");
            $lock->execute([$id, $uid]);
            $cur = $lock->fetch();
            if ($cur && $cur['status'] === 'out' && $cur['return_by'] && strtotime($cur['return_by']) > time()) {
                $cost = $hours * (float)$hourAddon['price'];
                $newReturn = date('Y-m-d H:i:s', strtotime($cur['return_by']) + $hours * 3600);
                $pdo->prepare('UPDATE rentals SET extra_hours = extra_hours + ?, return_by = ?, total = total + ? WHERE id = ?')->execute([$hours, $newReturn, $cost, $id]);
                $pdo->prepare('UPDATE payments SET total = total + ?, balance = balance + ? WHERE rental_id = ?')->execute([$cost, $cost, $id]);
                $pdo->prepare('INSERT INTO rental_addons (rental_id, addon_id, quantity, price) VALUES (?,?,?,?)')->execute([$id, $hourAddon['id'], $hours, $cost]);
                notify_admins('rental_extended', 'RENTAL EXTENDED', current_user()['name'] . ' extended ' . $what . ' by ' . $hours . ' hour' . ($hours > 1 ? 's' : '') . '.', 'pages/admin.php');
                $pdo->commit();
                flash('Extended by ' . $hours . ' hour' . ($hours > 1 ? 's' : '') . ' (+₱' . number_format($cost, 0) . ').');
            } else {
                $pdo->rollBack();
                flash('You can only extend a rental that is running and not yet overdue.', 'error');
            }
        }

    } elseif ($action === 'review') {                    // one review per returned rental
        $rating = (int)($_POST['rating'] ?? 0);
        $comment = trim($_POST['comment'] ?? '');
        try {
            if ($r['status'] !== 'returned') throw new RuntimeException('You can review a rental after it is returned.');
            if ($rating < 1 || $rating > 5)  throw new RuntimeException('Choose a rating from 1 to 5.');
            if (mb_strlen($comment) > 500)   throw new RuntimeException('Keep the review under 500 characters.');
            $photo = upload_image($_FILES['photo'] ?? null, 'reviews');
            $pdo->prepare('INSERT INTO reviews (rental_id, user_id, camera_id, rating, comment, photo, is_anonymous) VALUES (?,?,?,?,?,?,?)')
                ->execute([$id, $uid, $r['camera_id'], $rating, $comment ?: null, $photo, empty($_POST['anonymous']) ? 0 : 1]);
            flash('Thanks for your review!');
        } catch (RuntimeException $ex) {
            flash($ex->getMessage(), 'error');
        } catch (PDOException $ex) {
            flash($ex->getCode() === '23000' ? 'You already reviewed this rental.' : 'Could not save your review.', 'error');
        }
    }
    header('Location: ' . base_url($back)); exit;
}

$stmt = $pdo->prepare('SELECT r.*, c.brand, c.model, c.image, p.method, p.downpayment, p.balance, p.status AS pay_status, rv.rating
                       FROM rentals r JOIN cameras c ON c.id = r.camera_id
                       LEFT JOIN payments p ON p.rental_id = r.id
                       LEFT JOIN reviews rv ON rv.rental_id = r.id
                       WHERE r.user_id = ? ORDER BY r.created_at DESC, r.id DESC');
$stmt->execute([$uid]);
$all = $stmt->fetchAll();

$counts = array_fill_keys(array_keys($TABS), 0);
$rows = [];
foreach ($all as $r) {
    foreach ($TABS as $key => [$label, $statuses]) {
        if (in_array($r['status'], $statuses, true)) { $counts[$key]++; if ($key === $tab) $rows[] = $r; }
    }
}
$METHODS = ['gcash' => 'GCash', 'cash_on_pickup' => 'Cash on pickup', 'bank_transfer' => 'Bank transfer'];
$hourPrice = (float)($pdo->query("SELECT price FROM addons WHERE price_type = 'per_hour' AND is_active = 1 ORDER BY id LIMIT 1")->fetchColumn() ?: 25);

$pageTitle = 'My Rentals';
require __DIR__ . '/../includes/header.php';
?>
<link rel="stylesheet" href="<?= base_url('assets/css/rentals.css') ?>">
<h1>My Rentals</h1>
<?php if (isset($_GET['ok'])): ?><p class="success">Rental requested! We'll confirm it soon.</p><?php endif; ?>

<nav class="chips" aria-label="Rental tabs">
  <?php foreach ($TABS as $key => [$label, $s]): ?>
    <a class="<?= $key === $tab ? 'on' : '' ?>"<?= $key === $tab ? ' aria-current="page"' : '' ?> href="?tab=<?= $key ?>"><?= e($label) ?> (<?= (int)$counts[$key] ?>)</a>
  <?php endforeach; ?>
</nav>

<?php if (!$rows): ?>
  <div class="empty"><strong>Nothing in <?= e(strtolower($TABS[$tab][0])) ?>.</strong>
    <p><?= $tab === 'active' ? 'Find something to shoot with.' : 'Rentals will show up here.' ?></p>
    <a class="btn" href="<?= base_url('index.php') ?>">Browse gear</a></div>
<?php endif; ?>

<?php foreach ($rows as $r):
    $what = $r['brand'] . ' ' . $r['model'] . ($r['qty'] > 1 ? ' ×' . (int)$r['qty'] : '');
    $secs = $r['return_by'] ? strtotime($r['return_by']) - time() : null; ?>
  <section class="panel rental">
    <header>
      <h3><?= e($what) ?></h3>
      <span class="status <?= e($r['status']) ?>"><?= e(status_label($r['status'])) ?></span>
    </header>
    <p class="meta fine">
      <?= e(date('M j', strtotime($r['start_date']))) ?> → <?= e(date('M j, Y', strtotime($r['end_date']))) ?>
      · pickup <?= e(date('g:i A', strtotime($r['pickup_time']))) ?>
      · Total <strong>₱<?= number_format($r['total'], 2) ?></strong>
      <?php if ($r['method']): ?>· <?= e($METHODS[$r['method']] ?? $r['method']) ?> · downpayment ₱<?= number_format($r['downpayment'], 2) ?> (<?= e(str_replace('_', ' ', $r['pay_status'])) ?>)<?php endif; ?>
    </p>

    <?php if ($r['status'] === 'pending'): ?>
      <p class="muted">Waiting for staff approval.</p>
      <form method="post" class="inline" onsubmit="return confirm('Cancel this rental request?')">
        <input type="hidden" name="csrf" value="<?= csrf_token() ?>"><input type="hidden" name="tab" value="<?= e($tab) ?>">
        <input type="hidden" name="id" value="<?= (int)$r['id'] ?>"><input type="hidden" name="action" value="cancel">
        <button class="btn small ghost">Cancel request</button>
      </form>

    <?php elseif ($r['status'] === 'approved'): ?>
      <p>Approved! Pick it up on <strong><?= e(date('M j', strtotime($r['start_date']))) ?> at <?= e(date('g:i A', strtotime($r['pickup_time']))) ?></strong>.</p>

    <?php elseif ($r['status'] === 'out' || $r['status'] === 'overdue'):
        $isLate = $r['status'] === 'overdue' || ($secs !== null && $secs <= 0); ?>
      <?php if ($r['return_by']): ?>
        <div class="countdown <?= $isLate ? 'over' : ($secs <= 3600 ? 'warn' : '') ?>" data-seconds="<?= max(0, (int)$secs) ?>">
          <small data-label><?= $isLate ? 'OVERDUE' : ($secs <= 3600 ? '1H LEFT' : 'TIME REMAINING') ?></small>
          <span data-clock>--:--:--</span>
        </div>
        <p class="fine center">Return by <strong><?= e(date('M j, Y · g:i A', strtotime($r['return_by']))) ?></strong></p>
      <?php endif; ?>
      <?php if ($isLate): $fee = late_fee_amount($r['return_by']); ?>
        <p class="alert" role="alert">Please hand the camera over to the owner now.<?= $fee > 0 ? ' Late fee so far: ₱' . number_format($fee, 0) . '.' : '' ?></p>
      <?php else: ?>
        <form method="post" class="inline">
          <input type="hidden" name="csrf" value="<?= csrf_token() ?>"><input type="hidden" name="tab" value="<?= e($tab) ?>">
          <input type="hidden" name="id" value="<?= (int)$r['id'] ?>"><input type="hidden" name="action" value="extend">
          <label class="fine">Need more time?
            <select name="hours" aria-label="Extra hours"><?php for ($h = 1; $h <= 12; $h++): ?><option value="<?= $h ?>"><?= $h ?> hr<?= $h > 1 ? 's' : '' ?></option><?php endfor; ?></select></label>
          <button class="btn small ghost">Extend (+₱<?= number_format($hourPrice, 0) ?>/hr)</button>
        </form>
      <?php endif; ?>
      <form method="post" class="inline" onsubmit="return confirm('Mark this camera as returned? Hand it to the owner for inspection.')">
        <input type="hidden" name="csrf" value="<?= csrf_token() ?>"><input type="hidden" name="tab" value="<?= e($tab) ?>">
        <input type="hidden" name="id" value="<?= (int)$r['id'] ?>"><input type="hidden" name="action" value="return">
        <button class="btn small">Mark camera as returned</button>
      </form>

    <?php elseif ($r['status'] === 'return_requested'): ?>
      <p class="muted">You marked this as returned. <strong>Awaiting owner confirmation.</strong> Please hand the camera to the owner for inspection.</p>

    <?php elseif ($r['status'] === 'returned'): ?>
      <p class="fine">Returned on <?= e(date('M j, Y · g:i A', strtotime($r['returned_at'] ?? $r['end_date']))) ?>.
        <?php if ($r['late_fee'] > 0): ?>Late fee: <strong>₱<?= number_format($r['late_fee'], 2) ?></strong>.<?php endif; ?></p>
      <?php if ($r['rating']): ?>
        <p class="stars" aria-label="<?= (int)$r['rating'] ?> out of 5"><?= str_repeat('★', (int)$r['rating']) . str_repeat('☆', 5 - (int)$r['rating']) ?></p>
      <?php else: ?>
        <details>
          <summary class="btn small ghost">Write a review</summary>
          <form method="post" enctype="multipart/form-data" class="form">
            <input type="hidden" name="csrf" value="<?= csrf_token() ?>"><input type="hidden" name="tab" value="<?= e($tab) ?>">
            <input type="hidden" name="id" value="<?= (int)$r['id'] ?>"><input type="hidden" name="action" value="review">
            <label>Rating <select name="rating"><?php for ($i = 5; $i >= 1; $i--): ?><option value="<?= $i ?>"><?= str_repeat('★', $i) ?></option><?php endfor; ?></select></label>
            <label>Your review <textarea name="comment" rows="3" maxlength="500"></textarea></label>
            <label>Photo (optional) <input type="file" name="photo" accept="image/*"></label>
            <label><input type="checkbox" name="anonymous" value="1"> Post anonymously</label>
            <button class="btn small">Submit review</button>
          </form>
        </details>
      <?php endif; ?>
      <p><a class="btn small ghost" href="<?= base_url('pages/camera.php?id=' . (int)$r['camera_id']) ?>">Rent again</a></p>

    <?php elseif ($r['status'] === 'rejected'): ?>
      <p class="muted">Sorry, this request was declined<?= $r['admin_remarks'] ? ': ' . e($r['admin_remarks']) : '.' ?></p>
    <?php endif; ?>
  </section>
<?php endforeach; ?>

<script>
// Live countdowns. Start from the server's remaining seconds, so a wrong clock on the phone doesn't matter.
(function () {
  var loaded = Date.now(), reloaded = false;
  var boxes = document.querySelectorAll('.countdown[data-seconds]');
  if (!boxes.length) return;
  function pad(n) { return String(n).padStart(2, '0'); }
  function tick() {
    boxes.forEach(function (box) {
      var left = Math.max(0, +box.dataset.seconds - Math.floor((Date.now() - loaded) / 1000));
      var d = Math.floor(left / 86400), h = Math.floor(left % 86400 / 3600), m = Math.floor(left % 3600 / 60), s = left % 60;
      box.querySelector('[data-clock]').textContent = (d ? d + 'd ' : '') + pad(h) + ':' + pad(m) + ':' + pad(s);
      var label = box.querySelector('[data-label]');
      box.classList.toggle('warn', left > 0 && left <= 3600);
      box.classList.toggle('over', left === 0);
      label.textContent = left === 0 ? 'OVERDUE' : (left <= 3600 ? '1H LEFT' : 'TIME REMAINING');
      if (left === 0 && !reloaded && box.dataset.seconds !== '0') { reloaded = true; setTimeout(function () { location.reload(); }, 1500); }
    });
  }
  tick(); setInterval(tick, 1000);
})();
</script>
<?php require __DIR__ . '/../includes/footer.php'; ?>
