<?php
require __DIR__ . '/../includes/auth.php';
$stmt = $pdo->prepare('SELECT * FROM cameras WHERE id = ?');
$stmt->execute([(int)($_GET['id'] ?? 0)]);
$cam = $stmt->fetch();
if (!$cam) { http_response_code(404); die('Camera not found.'); }

$error = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    require_login();
    check_csrf();
    $start = $_POST['start_date'] ?? ''; $end = $_POST['end_date'] ?? '';
    $s = DateTime::createFromFormat('Y-m-d', $start); $en = DateTime::createFromFormat('Y-m-d', $end);
    if ($cam['stock'] < 1) {
        $error = 'This item is not available for rent right now.';
    } elseif (!$s || !$en || $s > $en || $s < new DateTime('today')) {
        $error = 'Please choose valid dates (start today or later, end after start).';
    } else {
        // Check availability: overlapping active rentals must be fewer than stock
        $ov = $pdo->prepare("SELECT COUNT(*) FROM rentals WHERE camera_id = ? AND status IN ('pending','approved','out') AND start_date <= ? AND end_date >= ?");
        $ov->execute([$cam['id'], $end, $start]);
        if ($ov->fetchColumn() >= $cam['stock']) {
            $error = 'Sorry, this item is fully booked for those dates.';
        } else {
            $days = $s->diff($en)->days + 1;
            $pdo->prepare('INSERT INTO rentals (user_id, camera_id, start_date, end_date, total) VALUES (?,?,?,?,?)')
                ->execute([current_user()['id'], $cam['id'], $start, $end, $days * $cam['daily_rate']]);
            header('Location: ' . base_url('pages/my-rentals.php?ok=1')); exit;
        }
    }
}
$pageTitle = $cam['brand'] . ' ' . $cam['model'];
require __DIR__ . '/../includes/header.php';
?>
<a class="back" href="<?= base_url('index.php') ?>">← All gear</a>
<article class="detail">
  <div class="thumb big">
    <?= camera_img($cam) ?>
  </div>
  <div class="detail-info">
    <span class="tag"><?= e($cam['category']) ?></span>
    <h1><?= e($cam['brand'] . ' ' . $cam['model']) ?></h1>
    <p><?= e($cam['description']) ?></p>
    <div class="facts">
      <div><span>Price</span><strong>₱<?= number_format($cam['daily_rate'], 0) ?><small>/day</small></strong></div>
      <div><span>Units</span><strong><?= (int)$cam['stock'] ?></strong></div>
      <div><span>Category</span><strong><?= e($cam['category']) ?></strong></div>
    </div>
    <?php if ($error): ?><p class="alert" role="alert"><?= e($error) ?></p><?php endif; ?>
    <?php if ($cam['stock'] < 1): ?>
      <p class="alert" role="alert">This item is not available for rent right now.</p>
    <?php elseif (is_logged_in()): ?>
      <form method="post" class="form panel" id="rent-form" data-rate="<?= e($cam['daily_rate']) ?>">
        <input type="hidden" name="csrf" value="<?= csrf_token() ?>">
        <h3>Book this item</h3>
        <div class="two">
        <label>Start date <input type="date" name="start_date" min="<?= date('Y-m-d') ?>" required></label>
        <label>End date <input type="date" name="end_date" min="<?= date('Y-m-d') ?>" required></label>
        </div>
        <p id="rent-total" aria-live="polite"></p>
        <?php if (is_admin()): ?><p><a href="<?= base_url('pages/admin-cameras.php?edit=' . $cam['id']) ?>#camera-form">Edit this camera</a></p><?php endif; ?>
        <button class="btn block">Request rental</button>
        <p class="fine">You'll pay at pickup. Requests stay pending until our staff approves them.</p>
      </form>
    <?php else: ?>
      <div class="panel"><p>Log in or create an account to book this item.</p><a class="btn" href="<?= base_url('pages/login.php') ?>">Log in to rent</a></div>
    <?php endif; ?>
  </div>
</article>
<?php require __DIR__ . '/../includes/footer.php'; ?>
