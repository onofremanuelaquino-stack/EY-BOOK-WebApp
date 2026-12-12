<?php
require __DIR__ . '/../includes/auth.php';
require_admin();

$currentAdminId = (int)(current_user()['id'] ?? 0);

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    check_csrf();
    $id     = (int)($_POST['id'] ?? 0);
    $action = (string)($_POST['action'] ?? 'role');

    if ($id <= 0) {
        flash('Invalid user selected.', 'error');
    } elseif ($id === $currentAdminId) {
        flash('You cannot modify or delete your own account while logged in.', 'error');
    } elseif ($action === 'delete') {
        try {
            $pdo->beginTransaction();

            $uStmt = $pdo->prepare('SELECT id, name, role FROM users WHERE id = ? FOR UPDATE');
            $uStmt->execute([$id]);
            $target = $uStmt->fetch();

            if (!$target) {
                $pdo->rollBack();
                flash('User not found.', 'error');
            } elseif (($target['role'] ?? '') === 'admin') {
                $pdo->rollBack();
                flash('Demote the user to customer before deleting.', 'error');
            } else {
                $rStmt = $pdo->prepare('SELECT COUNT(*) FROM rentals WHERE user_id = ?');
                $rStmt->execute([$id]);
                if ((int)$rStmt->fetchColumn() > 0) {
                    $pdo->rollBack();
                    flash('Cannot delete a user who already has rental records.', 'error');
                } else {
                    // Clean up dependent records before removing the user row
                    $delNotif = $pdo->prepare('DELETE FROM notifications WHERE user_id = ?');
                    $delNotif->execute([$id]);

                    $delMsg = $pdo->prepare('DELETE FROM messages WHERE sender_id = ? OR receiver_id = ?');
                    $delMsg->execute([$id, $id]);

                    $delIds = $pdo->prepare('DELETE FROM id_verifications WHERE user_id = ?');
                    $delIds->execute([$id]);

                    $pdo->prepare('DELETE FROM users WHERE id = ?')->execute([$id]);
                    $pdo->commit();

                    flash('User "' . $target['name'] . '" deleted.');
                }
            }
        } catch (Throwable $ex) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            error_log('Admin delete user error: ' . $ex->getMessage());
            flash('Could not delete user right now.', 'error');
        }
    } else {
        $role = ($_POST['role'] ?? '') === 'admin' ? 'admin' : 'customer';
        $pdo->prepare('UPDATE users SET role = ? WHERE id = ?')->execute([$role, $id]);
        flash('Role updated.');
    }

    header('Location: ' . base_url('pages/admin-users.php'));
    exit;
}

$users = $pdo->query('SELECT u.id, u.name, u.email, u.role, u.created_at, COUNT(r.id) rentals
    FROM users u LEFT JOIN rentals r ON r.user_id = u.id GROUP BY u.id ORDER BY u.created_at DESC')->fetchAll();

$pageTitle = 'Admin — Users';
require __DIR__ . '/../includes/header.php';
?>
<?php $adminTitle = 'Users'; require __DIR__ . '/../includes/admin-nav.php'; ?>
<table class="table stack">
  <thead>
    <tr>
      <th scope="col">Name</th>
      <th scope="col">Email</th>
      <th scope="col">Joined</th>
      <th scope="col" class="num">Rentals</th>
      <th scope="col">Role</th>
      <th scope="col"><span class="sr">Actions</span></th>
    </tr>
  </thead>
  <tbody>
  <?php foreach ($users as $u2): $me = ((int)$u2['id'] === $currentAdminId); $hasRentals = ((int)$u2['rentals'] > 0); ?>
    <tr>
      <td data-label="Name">
        <span class="who-cell">
          <span class="avatar" aria-hidden="true"><?= e(strtoupper(mb_substr($u2['name'], 0, 1))) ?></span>
          <?= e($u2['name']) ?><?= $me ? ' <small>(you)</small>' : '' ?>
        </span>
      </td>
      <td data-label="Email"><?= e($u2['email']) ?></td>
      <td data-label="Joined"><?= e(substr($u2['created_at'] ?? '', 0, 10)) ?></td>
      <td data-label="Rentals" class="num"><?= (int)$u2['rentals'] ?></td>
      <td data-label="Role"><span class="status <?= $u2['role'] === 'admin' ? 'out' : '' ?>"><?= e($u2['role']) ?></span></td>
      <td class="actions" data-label="">
        <?php if (!$me): ?>
          <form method="post" class="inline">
            <input type="hidden" name="csrf" value="<?= csrf_token() ?>">
            <input type="hidden" name="id" value="<?= (int)$u2['id'] ?>">
            <input type="hidden" name="action" value="role">
            <?php if ($u2['role'] === 'admin'): ?>
              <button class="btn small ghost" name="role" value="customer" onclick="return confirm('Remove admin access from <?= e(addslashes($u2['name'])) ?>?')">Make customer</button>
            <?php else: ?>
              <button class="btn small" name="role" value="admin" onclick="return confirm('Give <?= e(addslashes($u2['name'])) ?> admin access?')">Make admin</button>
            <?php endif; ?>
          </form>

          <?php if ($u2['role'] !== 'admin' && !$hasRentals): ?>
            <form method="post" class="inline" onsubmit="return confirm('Permanently delete user <?= e(addslashes($u2['name'])) ?>?');">
              <input type="hidden" name="csrf" value="<?= csrf_token() ?>">
              <input type="hidden" name="id" value="<?= (int)$u2['id'] ?>">
              <input type="hidden" name="action" value="delete">
              <button type="submit" class="btn small danger">Delete</button>
            </form>
          <?php endif; ?>
        <?php endif; ?>
      </td>
    </tr>
  <?php endforeach; ?>
  </tbody>
</table>
<?php require __DIR__ . '/../includes/footer.php'; ?>