<?php
require __DIR__ . '/../includes/auth.php';
require_admin();
refresh_overdue();

// Next step(s) an admin can take from each status
$next = [
    'pending'          => ['approved' => 'Approve', 'rejected' => 'Reject'],
    'approved'         => ['out' => 'Mark picked up', 'cancelled' => 'Cancel'],
    'out'              => ['returned' => 'Confirm return'],
    'overdue'          => ['returned' => 'Confirm return'],
    'return_requested' => ['returned' => 'Confirm return'],
];
$STATUSES = ['pending', 'approved', 'out', 'overdue', 'return_requested', 'returned', 'cancelled', 'rejected'];
// True if this rental still fits in the camera's stock, counting every other rental that holds a unit
function units_free_for(PDO $pdo, array $r) {
    $st = $pdo->prepare('SELECT stock FROM cameras WHERE id = ? FOR UPDATE');
    $st->execute([$r['camera_id']]);
    $stock = (int)$st->fetchColumn();
    $holds = "'" . implode("','", ACTIVE_HOLD_STATUSES) . "'";
    $o = $pdo->prepare("SELECT start_date, end_date, qty FROM rentals WHERE camera_id = ? AND id <> ? AND status IN ($holds) AND start_date <= ? AND end_date >= ?");
    $o->execute([$r['camera_id'], $r['id'], $r['end_date'], $r['start_date']]);
    $others = $o->fetchAll();
    for ($d = strtotime($r['start_date']); $d <= strtotime($r['end_date']); $d += 86400) {
        $day = date('Y-m-d', $d); $used = (int)$r['qty'];
        foreach ($others as $x) if ($x['start_date'] <= $day && $x['end_date'] >= $day) $used += (int)$x['qty'];
        if ($used > $stock) return false;
    }
    return true;
}
$PAY_NEXT = ['unpaid' => ['downpayment_paid', 'Mark downpayment received'], 'downpayment_paid' => ['paid', 'Mark fully paid']];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    check_csrf();
    $id     = (int)($_POST['id'] ?? 0);
    $action = $_POST['action'] ?? 'status';
    $now    = date('Y-m-d H:i:s');

    $pdo->beginTransaction();
    $cur = $pdo->prepare('SELECT r.*, c.brand, c.model FROM rentals r JOIN cameras c ON c.id = r.camera_id WHERE r.id = ? FOR UPDATE');
    $cur->execute([$id]);
    $r = $cur->fetch();
    $what = $r ? $r['brand'] . ' ' . $r['model'] : '';

    if (!$r) {
        flash('Rental not found.', 'error');

    } elseif ($action === 'payment') {
        $pay = $pdo->prepare('SELECT status FROM payments WHERE rental_id = ? FOR UPDATE');
        $pay->execute([$id]);
        $ps = $pay->fetchColumn();
        if ($ps && isset($PAY_NEXT[$ps]) && !in_array($r['status'], ['cancelled', 'rejected'], true)) {
            $pdo->prepare('UPDATE payments SET status = ?, paid_at = IF(? = "paid", ?, paid_at) WHERE rental_id = ?')
                ->execute([$PAY_NEXT[$ps][0], $PAY_NEXT[$ps][0], $now, $id]);
            flash("Payment for rental #$id: " . str_replace('_', ' ', $PAY_NEXT[$ps][0]) . '.');
        } else {
            flash('That payment change is not allowed.', 'error');
        }

    } else {
        $status  = $_POST['status'] ?? '';
        $remarks = trim($_POST['remarks'] ?? '');
        if (!isset($next[$r['status']][$status])) {
            flash('That change is not allowed.', 'error');
        } elseif ($status === 'rejected' && $remarks === '') {
            flash('Add a short reason so the customer knows why.', 'error');
        } elseif (in_array($status, ['approved', 'out'], true) && !units_free_for($pdo, $r)) {
            flash("Not enough units for rental #$id on those dates (stock may have changed). Reject it or raise the stock first.", 'error');
        } else {
            $sets = ['status = ?']; $args = [$status];
            if ($status === 'rejected')  { $sets[] = 'admin_remarks = ?'; $args[] = $remarks; }
            if ($status === 'out') {
                $sets[] = 'picked_up_at = ?'; $args[] = $now;
                if (!$r['return_by']) { $sets[] = 'return_by = ?'; $args[] = $r['end_date'] . ' ' . $r['pickup_time']; }
            }
            if ($status === 'returned') {
                $fee = late_fee_amount($r['return_by'], $now);
                $sets[] = 'returned_at = ?'; $args[] = $now;
                $sets[] = 'late_fee = ?';    $args[] = $fee;
            }
            $args[] = $id;
            $pdo->prepare('UPDATE rentals SET ' . implode(', ', $sets) . ' WHERE id = ?')->execute($args);

            $uid = $r['user_id'];
            if ($status === 'approved')  notify($uid, 'rental_approved', 'RENTAL APPROVED', 'Your request to rent ' . $what . ' was approved by the owner.', 'pages/my-rentals.php');
            if ($status === 'rejected')  notify($uid, 'rental_rejected', 'REQUEST DECLINED', 'Your request for ' . $what . ' was declined: ' . $remarks, 'pages/my-rentals.php?tab=cancelled');
            if ($status === 'cancelled') notify($uid, 'rental_cancelled', 'RENTAL CANCELLED', 'Your rental of ' . $what . ' was cancelled by the owner.', 'pages/my-rentals.php?tab=cancelled');
            if ($status === 'returned')  notify($uid, 'return_confirmed', 'RETURN CONFIRMED', 'Owner confirmed inspection for ' . $what . '. Transaction completed! Tap to write a review.', 'pages/my-rentals.php?tab=completed');
            flash("Rental #$id is now " . status_label($status) . '.');
        }
    }
    $pdo->commit();
    header('Location: ' . base_url('pages/admin.php' . (isset($_GET['show']) ? '?show=' . urlencode($_GET['show']) : ''))); exit;
}

$show = $_GET['show'] ?? '';
$sql = 'SELECT r.*, c.brand, c.model, u.name, u.email, p.method, p.downpayment, p.status AS pay_status
        FROM rentals r JOIN cameras c ON c.id = r.camera_id JOIN users u ON u.id = r.user_id
        LEFT JOIN payments p ON p.rental_id = r.id';
$params = [];
if (in_array($show, $STATUSES, true)) { $sql .= ' WHERE r.status = ?'; $params[] = $show; }
$stmt = $pdo->prepare($sql . ' ORDER BY r.created_at DESC, r.id DESC');
$stmt->execute($params);
$rows = $stmt->fetchAll();

$counts = $pdo->query('SELECT status, COUNT(*) n FROM rentals GROUP BY status')->fetchAll(PDO::FETCH_KEY_PAIR);
$earned = $pdo->query("SELECT COALESCE(SUM(total + late_fee),0) FROM rentals WHERE status IN ('approved','out','overdue','return_requested','returned')")->fetchColumn();
$METHODS = ['gcash' => 'GCash', 'cash_on_pickup' => 'Cash on pickup', 'bank_transfer' => 'Bank transfer'];

$pageTitle = 'Admin — Rentals';
require __DIR__ . '/../includes/header.php';
?>
<link rel="stylesheet" href="<?= base_url('assets/css/rentals.css') ?>">
<?php $adminTitle = 'Rentals'; require __DIR__ . '/../includes/admin-nav.php'; ?>

<div class="stats">
  <div class="<?= ($counts['pending'] ?? 0) ? 'attn' : '' ?>"><i><svg viewBox="0 0 24 24" width="20" height="20" aria-hidden="true" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="12" r="10"/><path d="M12 6v6l4 2"/></svg></i><strong><?= (int)($counts['pending'] ?? 0) ?></strong><span>Pending approval</span></div>
  <div><i><svg viewBox="0 0 24 24" width="20" height="20" aria-hidden="true" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M5 12h14M12 5l7 7-7 7"/></svg></i><strong><?= (int)($counts['out'] ?? 0) ?></strong><span>Out now</span></div>
  <div class="<?= ($counts['overdue'] ?? 0) ? 'attn' : '' ?>"><i><svg viewBox="0 0 24 24" width="20" height="20" aria-hidden="true" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M10.3 3.9 1.8 18a2 2 0 0 0 1.7 3h17a2 2 0 0 0 1.7-3L13.7 3.9a2 2 0 0 0-3.4 0zM12 9v4M12 17h.01"/></svg></i><strong><?= (int)($counts['overdue'] ?? 0) + (int)($counts['return_requested'] ?? 0) ?></strong><span>Overdue / to confirm</span></div>
  <div><i><svg viewBox="0 0 24 24" width="20" height="20" aria-hidden="true" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M12 2v20M17 5H9.5a3.5 3.5 0 0 0 0 7h5a3.5 3.5 0 0 1 0 7H6"/></svg></i><strong>₱<?= number_format($earned, 2) ?></strong><span>Booked revenue</span></div>
</div>

<nav class="chips seg" aria-label="Filter by status">
  <a class="<?= $show === '' ? 'on' : '' ?>"<?= $show === '' ? ' aria-current="page"' : '' ?> href="?">All <b><?= array_sum($counts) ?></b></a>
  <?php foreach ($STATUSES as $s): ?>
    <a class="<?= $s === $show ? 'on' : '' ?>"<?= $s === $show ? ' aria-current="page"' : '' ?> href="?show=<?= $s ?>"><?= e(status_label($s)) ?> <b><?= (int)($counts[$s] ?? 0) ?></b></a>
  <?php endforeach; ?>
</nav>

<?php if (!$rows): ?><div class="empty"><strong>No rentals here.</strong><p>Nothing matches this filter yet.</p><?php if ($show): ?><a class="btn ghost" href="?">Show all rentals</a><?php endif; ?></div><?php else: ?>
<table class="table stack">
  <thead><tr><th scope="col">#</th><th scope="col">Customer</th><th scope="col">Item</th><th scope="col">Dates</th><th scope="col" class="num">Total</th><th scope="col">Status</th><th scope="col">Payment</th><th scope="col">Action</th></tr></thead><tbody>
  <?php foreach ($rows as $r): ?>
  <tr>
    <td data-label="#">#<?= (int)$r['id'] ?></td>
    <td data-label="Customer"><?= e($r['name']) ?><br><small><?= e($r['email']) ?></small></td>
    <td data-label="Item"><?= e($r['brand'] . ' ' . $r['model']) ?><?= $r['qty'] > 1 ? ' ×' . (int)$r['qty'] : '' ?></td>
    <td data-label="Dates"><?= e(date('M j', strtotime($r['start_date']))) ?> → <?= e(date('M j, Y', strtotime($r['end_date']))) ?>
      <?php if ($r['return_by']): ?><br><small>return by <?= e(date('M j, g:i A', strtotime($r['return_by']))) ?></small><?php endif; ?></td>
    <td data-label="Total" class="num">₱<?= number_format($r['total'], 2) ?>
      <?php $fee = in_array($r['status'], ['out', 'overdue', 'return_requested'], true) ? late_fee_amount($r['return_by']) : (float)$r['late_fee'];
            if ($fee > 0): ?><br><small>+₱<?= number_format($fee, 0) ?> late fee</small><?php endif; ?></td>
    <td data-label="Status"><span class="status <?= e($r['status']) ?>"><?= e(status_label($r['status'])) ?></span>
      <?php if ($r['admin_remarks']): ?><br><small><?= e($r['admin_remarks']) ?></small><?php endif; ?></td>
    <td data-label="Payment"><?php if ($r['method']): ?><?= e($METHODS[$r['method']] ?? $r['method']) ?><br><small><?= e(str_replace('_', ' ', $r['pay_status'])) ?> · down ₱<?= number_format($r['downpayment'], 0) ?></small>
      <?php if (isset($PAY_NEXT[$r['pay_status']]) && !in_array($r['status'], ['cancelled', 'rejected'], true)): ?>
        <form method="post"><input type="hidden" name="csrf" value="<?= csrf_token() ?>"><input type="hidden" name="id" value="<?= (int)$r['id'] ?>"><input type="hidden" name="action" value="payment">
          <button class="btn small ghost"><?= e($PAY_NEXT[$r['pay_status']][1]) ?></button></form>
      <?php endif; ?><?php else: ?>—<?php endif; ?></td>
    <td class="actions" data-label="Action">
      <?php foreach ($next[$r['status']] ?? [] as $s => $label): ?>
      <form method="post">
        <input type="hidden" name="csrf" value="<?= csrf_token() ?>">
        <input type="hidden" name="id" value="<?= (int)$r['id'] ?>">
        <?php if ($s === 'rejected'): ?><input class="reason" name="remarks" placeholder="Reason" maxlength="200" required aria-label="Reason for rejecting"><?php endif; ?>
        <button class="btn small <?= in_array($s, ['cancelled', 'rejected'], true) ? 'danger' : '' ?>" name="status" value="<?= $s ?>"<?= $s === 'cancelled' ? ' onclick="return confirm(\'Cancel rental #' . (int)$r['id'] . '?\')"' : '' ?>><?= e($label) ?></button>
      </form>
      <?php endforeach; ?>
    </td>
  </tr>
  <?php endforeach; ?>
</tbody></table>
<?php endif; ?>
<?php require __DIR__ . '/../includes/footer.php'; ?>
