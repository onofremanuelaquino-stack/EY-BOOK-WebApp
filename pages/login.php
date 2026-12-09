<?php
require __DIR__ . '/../includes/auth.php';
$error = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    check_csrf();
    $stmt = $pdo->prepare('SELECT * FROM users WHERE email = ?');
    $stmt->execute([trim($_POST['email'] ?? '')]);
    $user = $stmt->fetch();
    if ($user && password_verify($_POST['password'] ?? '', $user['password_hash'])) {
        session_regenerate_id(true);
        $_SESSION['user'] = ['id' => $user['id'], 'name' => $user['name'], 'role' => $user['role']];
        header('Location: ' . base_url($user['role'] === 'admin' ? 'pages/admin.php' : 'index.php')); exit;
    }
    $error = 'Wrong email or password.';
}
$pageTitle = 'Login';
require __DIR__ . '/../includes/header.php';
?>
<form method="post" class="form narrow">
  <h1>Welcome back</h1>
  <p class="muted">Log in to book gear and track your rentals.</p>
  <?php if ($error): ?><p class="alert" role="alert"><?= e($error) ?></p><?php endif; ?>
  <input type="hidden" name="csrf" value="<?= csrf_token() ?>">
  <label>Email <input type="email" name="email" autocomplete="email" required></label>
  <label>Password <input type="password" name="password" autocomplete="current-password" required></label>
  <button class="btn block">Log in</button>
  <p class="muted center">No account? <a href="<?= base_url('pages/register.php') ?>">Sign up</a></p>
</form>
<?php require __DIR__ . '/../includes/footer.php'; ?>
