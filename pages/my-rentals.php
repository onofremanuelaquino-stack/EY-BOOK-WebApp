<?php
require __DIR__ . '/../includes/auth.php';
require_login();
$stmt = $pdo->prepare('SELECT r.*, c.brand, c.model FROM rentals r JOIN cameras c ON c.id = r.camera_id WHERE r.user_id = ? ORDER BY r.created_at DESC');
$stmt->execute([current_user()['id']]);
$rows = $stmt->fetchAll();
$pageTitle = 'My Rentals';
require __DIR__ . '/../includes/header.php';
?>
<h1>My Rentals</h1>
<?php if (isset($_GET['ok'])): ?><p class="success">Rental requested! We'll confirm it soon.</p><?php endif; ?>
<?php if (!$rows): ?><p>No rentals yet. <a href="<?= base_url('index.php') ?>">Browse gear</a>.</p><?php else: ?>
<table class="table">
  <tr><th>Item</th><th>Dates</th><th>Total</th><th>Status</th></tr>
  <?php foreach ($rows as $r): ?>
  <tr>
    <td><?= e($r['brand'] . ' ' . $r['model']) ?></td>
    <td><?= e($r['start_date']) ?> → <?= e($r['end_date']) ?></td>
    <td>₱<?= number_format($r['total'], 2) ?></td>
    <td><span class="status <?= e($r['status']) ?>"><?= e($r['status']) ?></span></td>
  </tr>
  <?php endforeach; ?>
</table>
<?php endif; ?>
<?php require __DIR__ . '/../includes/footer.php'; ?>
