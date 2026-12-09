<?php
require __DIR__ . '/../includes/auth.php';
require_admin();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    check_csrf();
    $id = (int)($_POST['id'] ?? 0);
    $role = ($_POST['role'] ?? '') === 'admin' ? 'admin' : 'customer';
    if ($id === (int)current_user()['id']) {
        flash('You can\'t change your own role.', 'error');
    } else {
        $pdo->prepare('UPDATE users SET role = ? WHERE id = ?')->execute([$role, $id]);
        flash('Role updated.');
    }
    header('Location: ' . base_url('pages/admin-users.php')); exit;
}

$users = $pdo->query('SELECT u.id, u.name, u.email, u.role, u.created_at, COUNT(r.id) rentals
    FROM users u LEFT JOIN rentals r ON r.user_id = u.id GROUP BY u.id ORDER BY u.created_at DESC')->fetchAll();
$pageTitle = 'Admin — Users';
require __DIR__ . '/../includes/header.php';
?>
<?php $adminTitle = 'Users'; require __DIR__ . '/../includes/admin-nav.php'; ?>
<table class="table stack">
  <thead><tr><th scope="col">Name</th><th scope="col">Email</th><th scope="col">Joined</th><th scope="col" class="num">Rentals</th><th scope="col">Role</th><th scope="col"><span class="sr">Actions</span></th></tr></thead><tbody>
  <?php foreach ($users as $u2): $me = $u2['id'] == current_user()['id']; ?>
  <tr>
    <td data-label="Name"><span class="who-cell"><span class="avatar" aria-hidden="true"><?= e(strtoupper(mb_substr($u2['name'], 0, 1))) ?></span><?= e($u2['name']) ?><?= $me ? ' <small>(you)</small>' : '' ?></span></td>
    <td data-label="Email"><?= e($u2['email']) ?></td>
    <td data-label="Joined"><?= e(substr($u2['created_at'] ?? '', 0, 10)) ?></td>
    <td data-label="Rentals" class="num"><?= (int)$u2['rentals'] ?></td>
    <td data-label="Role"><span class="status <?= $u2['role'] === 'admin' ? 'out' : '' ?>"><?= e($u2['role']) ?></span></td>
    <td class="actions" data-label="">
      <?php if (!$me): ?>
      <form method="post">
        <input type="hidden" name="csrf" value="<?= csrf_token() ?>">
        <input type="hidden" name="id" value="<?= (int)$u2['id'] ?>">
        <?php if ($u2['role'] === 'admin'): ?>
          <button class="btn small ghost" name="role" value="customer" onclick="return confirm('Remove admin access from <?= e(addslashes($u2['name'])) ?>?')">Make customer</button>
        <?php else: ?>
          <button class="btn small" name="role" value="admin" onclick="return confirm('Give <?= e(addslashes($u2['name'])) ?> admin access?')">Make admin</button>
        <?php endif; ?>
      </form>
      <?php endif; ?>
    </td>
  </tr>
  <?php endforeach; ?>
</tbody></table>
<?php require __DIR__ . '/../includes/footer.php'; ?>
