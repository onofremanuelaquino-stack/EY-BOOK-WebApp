<?php
require __DIR__ . '/../includes/auth.php';

$token = trim($_GET['token'] ?? $_POST['token'] ?? '');
$error = '';
$user = null;

if ($token !== '') {
    $st = $pdo->prepare('SELECT id, email, reset_expires FROM users WHERE reset_token = ? LIMIT 1');
    $st->execute([hash('sha256', $token)]);   // only the hash is stored
    $user = $st->fetch() ?: null;
    if (!$user || !$user['reset_expires'] || strtotime($user['reset_expires']) < time()) {
        $error = 'This reset link is invalid or has expired.';
        $user = null;
    }
} else {
    $error = 'Missing reset token.';
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && $user) {
    check_csrf();
    $pass = $_POST['password'] ?? '';
    $confirm = $_POST['confirm_password'] ?? '';

    if (strlen($pass) < 8) {
        $error = 'Password must be at least 8 characters.';
    } elseif ($pass !== $confirm) {
        $error = 'Passwords do not match.';
    } else {
        $hash = password_hash($pass, PASSWORD_DEFAULT);
        $pdo->prepare('UPDATE users SET password_hash = ?, reset_token = NULL, reset_expires = NULL WHERE id = ?')
            ->execute([$hash, $user['id']]);
        flash('Your password has been reset. You can now log in.');
        header('Location: ' . base_url('pages/login.php'));
        exit;
    }
}

$pageTitle = 'Reset Password';
require __DIR__ . '/../includes/header.php';
?>
<div class="narrow">
  <h1>Reset password</h1>
  <?php if ($error): ?>
    <p class="alert" role="alert"><?= e($error) ?></p>
  <?php endif; ?>

  <?php if ($user): ?>
    <p class="muted">Setting a new password for <strong><?= e($user['email']) ?></strong>.</p>
    <form method="post" class="form" style="margin-top:14px;">
      <input type="hidden" name="csrf" value="<?= csrf_token() ?>">
      <input type="hidden" name="token" value="<?= e($token) ?>">
      <label>New password <input type="password" name="password" minlength="8" required></label>
      <label>Confirm password <input type="password" name="confirm_password" minlength="8" required></label>
      <button class="btn block">Save new password</button>
    </form>
  <?php else: ?>
    <p><a class="btn ghost block" href="<?= base_url('pages/forgot-password.php') ?>">Request a new link</a></p>
  <?php endif; ?>
</div>
<?php require __DIR__ . '/../includes/footer.php'; ?>