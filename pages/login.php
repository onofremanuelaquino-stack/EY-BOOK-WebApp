<?php
require __DIR__ . '/../includes/auth.php';
$error = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    check_csrf();
    $email = mb_strtolower(trim($_POST['email'] ?? ''));
    $ip = $_SERVER['REMOTE_ADDR'] ?? '';
    // Brute-force guard: 5 failed tries per email+IP, or 20 per IP, within 15 minutes locks login
    $pdo->exec('CREATE TABLE IF NOT EXISTS login_attempts (id INT AUTO_INCREMENT PRIMARY KEY, email VARCHAR(190) NOT NULL, ip VARCHAR(45) NOT NULL,
                attempted_at DATETIME NOT NULL, INDEX (ip, attempted_at), INDEX (email, attempted_at))');
    $since = date('Y-m-d H:i:s', time() - 15 * 60);
    $cnt = $pdo->prepare('SELECT SUM(email = ?) per_email, COUNT(*) per_ip FROM login_attempts WHERE ip = ? AND attempted_at > ?');
    $cnt->execute([$email, $ip, $since]);
    $tries = $cnt->fetch();
    if ((int)$tries['per_email'] >= 5 || (int)$tries['per_ip'] >= 20) {
        $error = 'Too many failed attempts. Please wait 15 minutes and try again.';
    } else {
    $stmt = $pdo->prepare('SELECT * FROM users WHERE email = ?');
    $stmt->execute([$email]);
    $user = $stmt->fetch();
    if ($user && password_verify($_POST['password'] ?? '', $user['password_hash'])) {
        $pdo->prepare('DELETE FROM login_attempts WHERE email = ? AND ip = ?')->execute([$email, $ip]);
        session_regenerate_id(true);
        $_SESSION['user'] = ['id' => $user['id'], 'name' => $user['name'], 'role' => $user['role']];
        header('Location: ' . base_url($user['role'] === 'admin' ? 'pages/admin.php' : 'index.php')); exit;
    }
    $pdo->prepare('INSERT INTO login_attempts (email, ip, attempted_at) VALUES (?,?,?)')->execute([$email, $ip, date('Y-m-d H:i:s')]);
    $pdo->prepare('DELETE FROM login_attempts WHERE attempted_at < ?')->execute([date('Y-m-d H:i:s', time() - 86400)]);
    $left = 4 - (int)$tries['per_email'];
    $error = $left <= 0 ? 'Too many failed attempts. Please wait 15 minutes and try again.'
           : 'Wrong email or password.' . ($left <= 2 ? " $left attempt" . ($left > 1 ? 's' : '') . ' left before a 15-minute lock.' : '');
    }
}
$pageTitle = 'Login';
require __DIR__ . '/../includes/header.php';
?>
<form method="post" class="form narrow">
  <h1>Welcome back</h1>
  <p class="muted">Log in to book gear and track your rentals.</p>
  <?php if ($f = flash()): ?><p class="<?= $f[0] === 'error' ? 'alert' : 'success' ?>" role="status"><?= e($f[1]) ?></p><?php endif; ?>
  <?php if ($error): ?><p class="alert" role="alert"><?= e($error) ?></p><?php endif; ?>
  <input type="hidden" name="csrf" value="<?= csrf_token() ?>">
  <label>Email <input type="email" name="email" value="<?= e($_POST['email'] ?? '') ?>" autocomplete="email" required></label>
  <label>Password <input type="password" name="password" autocomplete="current-password" required></label>
  <p class="fine" style="text-align:right;margin-top:-6px"><a href="<?= base_url('pages/forgot-password.php') ?>">Forgot password?</a></p>
  <button class="btn block">Log in</button>
  <p class="muted center">No account? <a href="<?= base_url('pages/register.php') ?>">Sign up</a></p>
</form>
<?php require __DIR__ . '/../includes/footer.php'; ?>
