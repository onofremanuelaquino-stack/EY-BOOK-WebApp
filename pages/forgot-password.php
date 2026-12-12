<?php
require __DIR__ . '/../includes/auth.php';
require __DIR__ . '/../includes/mailer.php';
if (is_logged_in()) { header('Location: ' . base_url('index.php')); exit; }

$sent = false; $error = ''; $devLink = null; $email = '';
$isLocal = in_array($_SERVER['REMOTE_ADDR'] ?? '', ['127.0.0.1', '::1'], true);

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    check_csrf();
    $email = trim($_POST['email'] ?? '');
    if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $error = 'Enter a valid email address.';
    } elseif (($_SESSION['reset_sent_at'] ?? 0) > time() - 60) {
        $error = 'Please wait a minute before requesting another link.';
    } else {
        $_SESSION['reset_sent_at'] = time();
        $st = $pdo->prepare('SELECT id, name, email FROM users WHERE email = ?');
        $st->execute([$email]);
        if ($u = $st->fetch()) {
            // Only a hash of the token is stored, so a leaked database can't be used to reset passwords
            $token = bin2hex(random_bytes(32));
            $pdo->prepare('UPDATE users SET reset_token = ?, reset_expires = ? WHERE id = ?')
                ->execute([hash('sha256', $token), date('Y-m-d H:i:s', time() + 3600), $u['id']]);

            $scheme = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ? 'https' : 'http';
            $link = $scheme . '://' . $_SERVER['HTTP_HOST'] . base_url('pages/reset-password.php?token=' . $token);
            $name = e($u['name']);
            $html = "<div style=\"font-family:Arial,sans-serif;max-width:480px;margin:auto;color:#1a1414\">
                <h2 style=\"color:#8B0000\">Reset your EyBook password</h2>
                <p>Hi $name,</p><p>We got a request to reset your password. This link works for 1 hour:</p>
                <p><a href=\"" . e($link) . "\" style=\"display:inline-block;background:#8B0000;color:#fff;padding:12px 22px;border-radius:999px;text-decoration:none;font-weight:bold\">Choose a new password</a></p>
                <p style=\"color:#6b6262;font-size:13px\">If you didn't ask for this, ignore this email. Your password stays the same.</p></div>";
            $text = "Hi {$u['name']},\n\nReset your EyBook password (link valid for 1 hour):\n$link\n\nIf you didn't ask for this, ignore this email.";

            $ok = send_mail($u['email'], 'Reset your EyBook password', $html, $text);
            if (!$ok && $isLocal) $devLink = $link;   // testing on this computer without email set up
            if (!$ok && !$isLocal) error_log('forgot-password: email not sent to user ' . $u['id']);
        }
        $sent = true;   // same message whether or not the email exists, so accounts can't be discovered
    }
}

$pageTitle = 'Forgot password';
require __DIR__ . '/../includes/header.php';
?>
<div class="narrow">
  <h1>Forgot password</h1>
  <?php if ($sent): ?>
    <p class="success" role="status">If an account exists for <strong><?= e($email) ?></strong>, we've sent a reset link. Check your inbox and spam folder. The link expires in 1 hour.</p>
    <?php if ($devLink): ?>
      <p class="alert" role="alert">Email isn't set up yet (config/mail.php), so here's the link for testing on this computer: <a href="<?= e($devLink) ?>">reset password</a></p>
    <?php endif; ?>
    <p class="muted center"><a href="<?= base_url('pages/login.php') ?>">Back to log in</a></p>
  <?php else: ?>
    <p class="muted">Enter your account email and we'll send you a link to choose a new password.</p>
    <form method="post" class="form" style="margin-top:14px;">
      <?php if ($error): ?><p class="alert" role="alert"><?= e($error) ?></p><?php endif; ?>
      <input type="hidden" name="csrf" value="<?= csrf_token() ?>">
      <label>Email <input type="email" name="email" value="<?= e($email) ?>" autocomplete="email" required></label>
      <button class="btn block">Send reset link</button>
      <p class="muted center">Remembered it? <a href="<?= base_url('pages/login.php') ?>">Log in</a></p>
    </form>
  <?php endif; ?>
</div>
<?php require __DIR__ . '/../includes/footer.php'; ?>
