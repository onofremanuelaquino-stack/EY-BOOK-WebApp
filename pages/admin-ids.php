<?php
require __DIR__ . '/../includes/auth.php';
require_admin();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    check_csrf();
    $vid     = (int)($_POST['verification_id'] ?? 0);
    $approve = ($_POST['action'] ?? '') === 'approve';
    $remarks = trim($_POST['remarks'] ?? '');
    if (!$approve && $remarks === '') {
        flash('Add a short reason so the customer knows what to fix.', 'error');
    } else {
        $pdo->beginTransaction();
        $st = $pdo->prepare("SELECT user_id FROM id_verifications WHERE id = ? AND status = 'pending' FOR UPDATE");
        $st->execute([$vid]);
        $userId = $st->fetchColumn();
        if ($userId) {
            $pdo->prepare('UPDATE id_verifications SET status = ?, remarks = ?, reviewed_by = ?, reviewed_at = NOW() WHERE id = ?')
                ->execute([$approve ? 'approved' : 'rejected', $remarks ?: null, current_user()['id'], $vid]);
            $pdo->prepare('UPDATE users SET id_status = ? WHERE id = ?')
                ->execute([$approve ? 'verified' : 'rejected', $userId]);
            if ($approve) {
                notify($userId, 'id_approved', 'ID VERIFIED', 'Your ID was approved. You can now book cameras.', 'index.php');
            } else {
                notify($userId, 'id_rejected', 'ID REJECTED', 'Your ID was rejected: ' . $remarks, 'pages/verify.php');
            }
            flash($approve ? 'ID approved.' : 'ID rejected.');
        }
        $pdo->commit();
    }
    header('Location: ' . base_url('pages/admin-ids.php')); exit;
}

$pending = $pdo->query("SELECT v.id, v.id_type, v.submitted_at, u.name, u.email, u.phone
                        FROM id_verifications v JOIN users u ON u.id = v.user_id
                        WHERE v.status = 'pending' ORDER BY v.submitted_at")->fetchAll();
$recent = $pdo->query("SELECT v.id_type, v.status, v.remarks, v.reviewed_at, u.name
                       FROM id_verifications v JOIN users u ON u.id = v.user_id
                       WHERE v.status <> 'pending' ORDER BY v.reviewed_at DESC LIMIT 10")->fetchAll();

$pageTitle = 'ID verification';
require __DIR__ . '/../includes/header.php';
?>
<h1>ID verification</h1>
<p class="muted"><?= count($pending) ?> waiting for review</p>

<?php if (!$pending): ?>
  <div class="empty"><strong>Nothing to review.</strong><p>New ID submissions show up here.</p></div>
<?php endif; ?>

<?php foreach ($pending as $v): ?>
  <section class="panel">
    <h3><?= e($v['name']) ?> <small class="muted">· <?= e($v['id_type']) ?></small></h3>
    <p class="fine"><?= e($v['email']) ?> · <?= e($v['phone']) ?> · submitted <?= e($v['submitted_at']) ?></p>
    <p><a href="<?= base_url('pages/id-image.php?id=' . $v['id']) ?>" target="_blank" rel="noopener">
       <img src="<?= base_url('pages/id-image.php?id=' . $v['id']) ?>" alt="ID of <?= e($v['name']) ?>"
            style="max-width:100%;max-height:260px;border-radius:.6rem"></a></p>
    <form method="post" class="form">
      <input type="hidden" name="csrf" value="<?= csrf_token() ?>">
      <input type="hidden" name="verification_id" value="<?= (int)$v['id'] ?>">
      <label>Reason (required if rejecting) <input name="remarks" maxlength="200" placeholder="e.g. Photo is blurry"></label>
      <button class="btn" name="action" value="approve">Approve</button>
      <button class="btn ghost" name="action" value="reject">Reject</button>
    </form>
  </section>
<?php endforeach; ?>

<?php if ($recent): ?>
  <h2>Recently reviewed</h2>
  <?php foreach ($recent as $r): ?>
    <p class="fine"><strong><?= e($r['name']) ?></strong> · <?= e($r['id_type']) ?> · <?= e($r['status']) ?>
      <?= $r['remarks'] ? '(' . e($r['remarks']) . ')' : '' ?> · <?= e($r['reviewed_at']) ?></p>
  <?php endforeach; ?>
<?php endif; ?>
<?php require __DIR__ . '/../includes/footer.php'; ?>
