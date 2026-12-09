<?php
require __DIR__ . '/../includes/auth.php';
require_login();
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    check_csrf();
    // Customers may cancel only their own rentals that are still pending
    $pdo->prepare("UPDATE rentals SET status = 'cancelled' WHERE id = ? AND user_id = ? AND status = 'pending'")
        ->execute([(int)($_POST['id'] ?? 0), current_user()['id']]);
    header('Location: ' . base_url('pages/my-rentals.php')); exit;
}
$stmt = $pdo->prepare('SELECT r.*, c.brand, c.model FROM rentals r JOIN cameras c ON c.id = r.camera_id WHERE r.user_id = ? ORDER BY r.created_at DESC');
$stmt->execute([current_user()['id']]);
$rows = $stmt->fetchAll();
$pageTitle = 'My Rentals';
require __DIR__ . '/../includes/header.php';
?>
<h1>My Rentals</h1>
<?php if (isset($_GET['ok'])): ?><p class="success">Rental requested! We'll confirm it soon.</p><?php endif; ?>
<?php if (!$rows): ?><div class="empty"><strong>No rentals yet.</strong><p>Find something to shoot with.</p><a class="btn" href="<?= base_url('index.php') ?>">Browse gear</a></div><?php else: ?>
<table class="table">
  <tr><th>Item</th><th>Dates</th><th>Total</th><th>Status</th><th></th></tr>
  <?php foreach ($rows as $r): ?>
  <tr>
    <td><?= e($r['brand'] . ' ' . $r['model']) ?></td>
    <td><?= e($r['start_date']) ?> → <?= e($r['end_date']) ?></td>
    <td>₱<?= number_format($r['total'], 2) ?></td>
    <td><span class="status <?= e($r['status']) ?>"><?= e($r['status']) ?></span></td>
    <td><?php if ($r['status'] === 'pending'): ?>
      <form method="post" onsubmit="return confirm('Cancel this rental request?')">
        <input type="hidden" name="csrf" value="<?= csrf_token() ?>">
        <input type="hidden" name="id" value="<?= (int)$r['id'] ?>">
        <button class="btn small ghost">Cancel</button>
      </form>
    <?php endif; ?></td>
  </tr>
  <?php endforeach; ?>
</table>
<?php endif; ?>
<?php require __DIR__ . '/../includes/footer.php'; ?>
