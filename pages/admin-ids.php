<?php
require __DIR__ . '/../includes/auth.php';
require_admin();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    check_csrf();
    $verId    = (int)($_POST['id'] ?? 0);
    $decision = $_POST['decision'] ?? '';
    $remarks  = trim($_POST['remarks'] ?? '');
    $adminId  = (int)current_user()['id'];
    $now      = date('Y-m-d H:i:s');

    if (!in_array($decision, ['approved', 'rejected'], true)) {
        flash('Invalid verification action.', 'error');
    } elseif ($decision === 'rejected' && $remarks === '') {
        flash('Add a short reason when rejecting an ID.', 'error');
    } else {
        $pdo->beginTransaction();
        $st = $pdo->prepare("
            SELECT v.id, v.user_id, v.id_type, v.status, u.name
            FROM id_verifications v
            JOIN users u ON u.id = v.user_id
            WHERE v.id = ?
            FOR UPDATE
        ");
        $st->execute([$verId]);
        $v = $st->fetch();

        if (!$v) {
            $pdo->rollBack();
            flash('ID submission not found.', 'error');
        } elseif ($v['status'] !== 'pending') {
            $pdo->rollBack();
            flash('This ID was already reviewed.', 'error');   // stops an old submission overriding a newer decision
        } else {
            $userStatus = $decision === 'approved' ? 'verified' : 'rejected';

            $pdo->prepare("
                UPDATE id_verifications
                SET status = ?, remarks = ?, reviewed_by = ?, reviewed_at = ?
                WHERE id = ?
            ")->execute([$decision, $remarks !== '' ? $remarks : null, $adminId, $now, $verId]);

            $pdo->prepare("UPDATE users SET id_status = ? WHERE id = ?")
                ->execute([$userStatus, (int)$v['user_id']]);

            if ($decision === 'approved') {
                notify(
                    (int)$v['user_id'],
                    'id_verified',
                    'ID VERIFIED',
                    'Your ' . $v['id_type'] . ' was approved. You can now book camera rentals!',
                    'index.php'
                );
                flash('ID approved for ' . $v['name'] . '.');
            } else {
                notify(
                    (int)$v['user_id'],
                    'id_rejected',
                    'ID REJECTED',
                    'Your ' . $v['id_type'] . ' was rejected: ' . $remarks,
                    'pages/verify.php'
                );
                flash('ID rejected for ' . $v['name'] . '.');
            }

            $pdo->commit();
        }
    }

    header('Location: ' . base_url('pages/admin-ids.php'));
    exit;
}

$filter = $_GET['status'] ?? 'pending';
$allowedFilters = ['pending', 'approved', 'rejected', 'all'];
if (!in_array($filter, $allowedFilters, true)) {
    $filter = 'pending';
}

$sql = "
    SELECT v.*, u.name, u.email, u.phone, u.id_status
    FROM id_verifications v
    JOIN users u ON u.id = v.user_id
";
$params = [];
if ($filter !== 'all') {
    $sql .= " WHERE v.status = ?";
    $params[] = $filter;
}
$sql .= " ORDER BY FIELD(v.status, 'pending', 'rejected', 'approved'), v.submitted_at DESC, v.id DESC";

$st = $pdo->prepare($sql);
$st->execute($params);
$submissions = $st->fetchAll();

$counts = $pdo->query("SELECT status, COUNT(*) n FROM id_verifications GROUP BY status")->fetchAll(PDO::FETCH_KEY_PAIR);

$pageTitle = 'Admin — ID Verifications';
require __DIR__ . '/../includes/header.php';
?>
<?php $adminTitle = 'ID Verifications'; require __DIR__ . '/../includes/admin-nav.php'; ?>

<nav class="chips seg" aria-label="Filter ID submissions">
  <a class="<?= $filter === 'pending' ? 'on' : '' ?>" href="?status=pending">Pending <b><?= (int)($counts['pending'] ?? 0) ?></b></a>
  <a class="<?= $filter === 'approved' ? 'on' : '' ?>" href="?status=approved">Approved <b><?= (int)($counts['approved'] ?? 0) ?></b></a>
  <a class="<?= $filter === 'rejected' ? 'on' : '' ?>" href="?status=rejected">Rejected <b><?= (int)($counts['rejected'] ?? 0) ?></b></a>
  <a class="<?= $filter === 'all' ? 'on' : '' ?>" href="?status=all">All <b><?= array_sum($counts) ?></b></a>
</nav>

<?php if (!$submissions): ?>
  <div class="empty">
    <strong>No ID submissions in <?= e($filter) ?></strong>
    <p>New sign-up IDs will appear here for review.</p>
  </div>
<?php else: ?>
  <table class="table stack">
    <thead>
      <tr>
        <th scope="col">User</th>
        <th scope="col">ID Type</th>
        <th scope="col">ID Sides</th>
        <th scope="col">Submitted</th>
        <th scope="col">Status</th>
        <th scope="col">Action</th>
      </tr>
    </thead>
    <tbody>
      <?php foreach ($submissions as $s): ?>
        <?php
          $subId = (int)$s['id'];
          $frontUrl = base_url('pages/id-image.php?id=' . $subId . '&side=front');
          $hasBack = !empty($s['id_back_photo']);
          $backUrl = base_url('pages/id-image.php?id=' . $subId . '&side=back');
        ?>
        <tr>
          <td data-label="User">
            <?= e($s['name']) ?><br>
            <small><?= e($s['email']) ?><?= !empty($s['phone']) ? ' · ' . e($s['phone']) : '' ?></small>
          </td>
          <td data-label="ID Type"><?= e($s['id_type']) ?></td>
          <td data-label="ID Sides">
            <div class="actions">
              <a class="btn small ghost" href="<?= e($frontUrl) ?>" target="_blank" rel="noopener">Front</a>
              <?php if ($hasBack): ?>
                <a class="btn small ghost" href="<?= e($backUrl) ?>" target="_blank" rel="noopener">Back</a>
              <?php else: ?>
                <span class="fine">No back photo</span>
              <?php endif; ?>
            </div>
          </td>
          <td data-label="Submitted"><?= e(date('M j, Y g:i A', strtotime($s['submitted_at']))) ?></td>
          <td data-label="Status">
            <span class="status <?= e($s['status']) ?>"><?= e(status_label($s['status'])) ?></span>
            <?php if (!empty($s['remarks'])): ?>
              <br><small><?= e($s['remarks']) ?></small>
            <?php endif; ?>
          </td>
          <td class="actions" data-label="Action">
            <?php if ($s['status'] === 'pending'): ?>
              <form method="post" class="inline">
                <input type="hidden" name="csrf" value="<?= csrf_token() ?>">
                <input type="hidden" name="id" value="<?= $subId ?>">
                <button class="btn small" name="decision" value="approved">Approve</button>
              </form>
              <form method="post" class="inline">
                <input type="hidden" name="csrf" value="<?= csrf_token() ?>">
                <input type="hidden" name="id" value="<?= $subId ?>">
                <input class="reason" name="remarks" placeholder="Reject reason" maxlength="255" required>
                <button class="btn small danger" name="decision" value="rejected">Reject</button>
              </form>
            <?php else: ?>
              <span class="fine">Reviewed</span>
            <?php endif; ?>
          </td>
        </tr>
      <?php endforeach; ?>
    </tbody>
  </table>
<?php endif; ?>

<?php require __DIR__ . '/../includes/footer.php'; ?>[cite: 15]