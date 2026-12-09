<?php
require __DIR__ . '/../includes/auth.php';
require_admin();

// Next step(s) an admin can take from each status
$next = [
    'pending'  => ['approved' => 'Approve', 'cancelled' => 'Cancel'],
    'approved' => ['out' => 'Mark out', 'cancelled' => 'Cancel'],
    'out'      => ['returned' => 'Mark returned'],
];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    check_csrf();
    $id = (int)($_POST['id'] ?? 0);
    $status = $_POST['status'] ?? '';
    $cur = $pdo->prepare('SELECT status FROM rentals WHERE id = ?');
    $cur->execute([$id]);
    $from = $cur->fetchColumn();
    if ($from && isset($next[$from][$status])) {
        $pdo->prepare('UPDATE rentals SET status = ? WHERE id = ?')->execute([$status, $id]);
        flash("Rental #$id is now $status.");
    } else {
        flash('That change is not allowed.', 'error');
    }
    header('Location: ' . base_url('pages/admin.php?' . http_build_query(['show' => $_GET['show'] ?? '']))); exit;
}

$show = $_GET['show'] ?? '';
$sql = 'SELECT r.*, c.brand, c.model, u.name, u.email FROM rentals r
    JOIN cameras c ON c.id = r.camera_id JOIN users u ON u.id = r.user_id';
$params = [];
if (in_array($show, ['pending','approved','out','returned','cancelled'], true)) { $sql .= ' WHERE r.status = ?'; $params[] = $show; }
$stmt = $pdo->prepare($sql . ' ORDER BY r.created_at DESC');
$stmt->execute($params);
$rows = $stmt->fetchAll();

$counts = $pdo->query('SELECT status, COUNT(*) n FROM rentals GROUP BY status')->fetchAll(PDO::FETCH_KEY_PAIR);
$earned = $pdo->query("SELECT COALESCE(SUM(total),0) FROM rentals WHERE status IN ('approved','out','returned')")->fetchColumn();

$pageTitle = 'Admin — Rentals';
require __DIR__ . '/../includes/header.php';
?>
<?php $adminTitle = 'Rentals'; require __DIR__ . '/../includes/admin-nav.php'; ?>

<div class="stats">
  <div class="<?= ($counts['pending'] ?? 0) ? 'attn' : '' ?>"><i><svg viewBox="0 0 24 24" width="20" height="20" aria-hidden="true" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="12" r="10"/><path d="M12 6v6l4 2"/></svg></i><strong><?= (int)($counts['pending'] ?? 0) ?></strong><span>Pending approval</span></div>
  <div><i><svg viewBox="0 0 24 24" width="20" height="20" aria-hidden="true" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M5 12h14M12 5l7 7-7 7"/></svg></i><strong><?= (int)($counts['out'] ?? 0) ?></strong><span>Out now</span></div>
  <div><i><svg viewBox="0 0 24 24" width="20" height="20" aria-hidden="true" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M8 6h13M8 12h13M8 18h13M3 6h.01M3 12h.01M3 18h.01"/></svg></i><strong><?= array_sum($counts) ?></strong><span>All rentals</span></div>
  <div><i><svg viewBox="0 0 24 24" width="20" height="20" aria-hidden="true" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M12 2v20M17 5H9.5a3.5 3.5 0 0 0 0 7h5a3.5 3.5 0 0 1 0 7H6"/></svg></i><strong>₱<?= number_format($earned, 2) ?></strong><span>Booked revenue</span></div>
</div>

<nav class="chips seg" aria-label="Filter by status">
  <a class="<?= $show === '' ? 'on' : '' ?>"<?= $show === '' ? ' aria-current="page"' : '' ?> href="?">All <b><?= array_sum($counts) ?></b></a>
  <?php foreach (['pending','approved','out','returned','cancelled'] as $s): ?>
    <a class="<?= $s === $show ? 'on' : '' ?>"<?= $s === $show ? ' aria-current="page"' : '' ?> href="?show=<?= $s ?>"><?= ucfirst($s) ?> <b><?= (int)($counts[$s] ?? 0) ?></b></a>
  <?php endforeach; ?>
</nav>

<?php if (!$rows): ?><div class="empty"><strong>No rentals here.</strong><p>Nothing matches this filter yet.</p><?php if ($show): ?><a class="btn ghost" href="?">Show all rentals</a><?php endif; ?></div><?php else: ?>
<table class="table stack">
  <thead><tr><th scope="col">#</th><th scope="col">Customer</th><th scope="col">Item</th><th scope="col">Dates</th><th scope="col" class="num">Total</th><th scope="col">Status</th><th scope="col">Action</th></tr></thead><tbody>
  <?php foreach ($rows as $r): ?>
  <tr>
    <td data-label="#">#<?= (int)$r['id'] ?></td>
    <td data-label="Customer"><?= e($r['name']) ?><br><small><?= e($r['email']) ?></small></td>
    <td data-label="Item"><?= e($r['brand'] . ' ' . $r['model']) ?></td>
    <td data-label="Dates"><?= e(date('M j', strtotime($r['start_date']))) ?> → <?= e(date('M j, Y', strtotime($r['end_date']))) ?></td>
    <td data-label="Total" class="num">₱<?= number_format($r['total'], 2) ?></td>
    <td data-label="Status"><span class="status <?= e($r['status']) ?>"><?= e($r['status']) ?></span></td>
    <td class="actions" data-label="Action">
      <?php foreach ($next[$r['status']] ?? [] as $s => $label): ?>
      <form method="post">
        <input type="hidden" name="csrf" value="<?= csrf_token() ?>">
        <input type="hidden" name="id" value="<?= (int)$r['id'] ?>">
        <button class="btn small <?= $s === 'cancelled' ? 'danger' : '' ?>" name="status" value="<?= $s ?>"<?= $s === 'cancelled' ? ' onclick="return confirm(\'Cancel rental #' . (int)$r['id'] . '?\')"' : '' ?>><?= $label ?></button>
      </form>
      <?php endforeach; ?>
    </td>
  </tr>
  <?php endforeach; ?>
</tbody></table>
<?php endif; ?>
<?php require __DIR__ . '/../includes/footer.php'; ?>
