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
    if (!$s || !$en || $s > $en || $s < new DateTime('today')) {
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
<article class="detail">
  <div class="thumb big">
    <?= $cam['image'] ? '<img src="' . e(base_url('assets/img/' . $cam['image'])) . '" alt="">' : '<span class="ph">' . e($cam['brand']) . '</span>' ?>
  </div>
  <div>
    <span class="tag"><?= e($cam['category']) ?></span>
    <h1><?= e($cam['brand'] . ' ' . $cam['model']) ?></h1>
    <p><?= e($cam['description']) ?></p>
    <p><strong>₱<?= number_format($cam['daily_rate'], 2) ?></strong> per day · <?= (int)$cam['stock'] ?> unit(s)</p>
    <?php if ($error): ?><p class="alert"><?= e($error) ?></p><?php endif; ?>
    <?php if (is_logged_in()): ?>
      <form method="post" class="form" id="rent-form" data-rate="<?= e($cam['daily_rate']) ?>">
        <input type="hidden" name="csrf" value="<?= csrf_token() ?>">
        <label>Start date <input type="date" name="start_date" min="<?= date('Y-m-d') ?>" required></label>
        <label>End date <input type="date" name="end_date" min="<?= date('Y-m-d') ?>" required></label>
        <p id="rent-total"></p>
        <button class="btn">Request rental</button>
      </form>
    <?php else: ?>
      <a class="btn" href="<?= base_url('pages/login.php') ?>">Log in to rent</a>
    <?php endif; ?>
  </div>
</article>
<?php require __DIR__ . '/../includes/footer.php'; ?>
