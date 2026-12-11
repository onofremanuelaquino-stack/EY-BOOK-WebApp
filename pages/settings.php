<?php
require __DIR__ . '/../includes/auth.php';
require_login();

$me = fresh_user(true);
$uid = (int)$me['id'];
$error = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    check_csrf();
    $section = $_POST['section'] ?? 'profile';

    if ($section === 'profile') {
        $name  = trim($_POST['name'] ?? '');
        $phone = trim($_POST['phone'] ?? '');
        if ($name === '') {
            $error = 'Name cannot be empty.';
        } elseif (mb_strlen($name) > 100 || mb_strlen($phone) > 20) {
            $error = 'Name or phone number is too long.';
        } else {
            try {
                $photo = upload_image($_FILES['profile_photo'] ?? null, 'profiles');
                $newPhoto = $photo ?? $me['profile_photo'];
                $pdo->prepare('UPDATE users SET name = ?, phone = ?, profile_photo = ? WHERE id = ?')
                    ->execute([$name, $phone !== '' ? $phone : null, $newPhoto, $uid]);
                $_SESSION['user']['name'] = $name;
                flash('Profile updated.');
                header('Location: ' . base_url('pages/settings.php'));
                exit;
            } catch (RuntimeException $ex) {
                $error = $ex->getMessage();
            }
        }
    } elseif ($section === 'password') {
        $current = $_POST['current_password'] ?? '';
        $newPass = $_POST['new_password'] ?? '';
        $confirm = $_POST['confirm_password'] ?? '';

        $st = $pdo->prepare('SELECT password_hash FROM users WHERE id = ?');
        $st->execute([$uid]);
        $hash = $st->fetchColumn();

        if (!$hash || !password_verify($current, $hash)) {
            $error = 'Current password is incorrect.';
        } elseif (strlen($newPass) < 8) {
            $error = 'New password must be at least 8 characters.';
        } elseif ($newPass !== $confirm) {
            $error = 'New password confirmation does not match.';
        } else {
            $newHash = password_hash($newPass, PASSWORD_DEFAULT);
            $pdo->prepare('UPDATE users SET password_hash = ? WHERE id = ?')->execute([$newHash, $uid]);
            flash('Password updated.');
            header('Location: ' . base_url('pages/settings.php'));
            exit;
        }
    }
    $me = fresh_user(true);
}

$pageTitle = 'Account Settings';
require __DIR__ . '/../includes/header.php';
?>
<div class="admin-head">
  <div>
    <span class="eyebrow">Account</span>
    <h1>Account Settings</h1>
  </div>
</div>

<?php if ($f = flash()): ?>
  <p class="<?= $f[0] === 'error' ? 'alert' : 'success' ?>" role="<?= $f[0] === 'error' ? 'alert' : 'status' ?>"><?= e($f[1]) ?></p>
<?php endif; ?>
<?php if ($error): ?>
  <p class="alert" role="alert"><?= e($error) ?></p>
<?php endif; ?>

<div class="admin-grid">
  <form method="post" enctype="multipart/form-data" class="form panel">
    <h2>Profile &amp; ID status</h2>
    <input type="hidden" name="csrf" value="<?= csrf_token() ?>">
    <input type="hidden" name="section" value="profile">

    <p class="fine">
      Email: <strong><?= e($me['email']) ?></strong> ·
      ID status: <span class="status <?= e($me['id_status']) ?>"><?= e(status_label($me['id_status'])) ?></span>
      <?php if ($me['id_status'] !== 'verified' && !is_admin()): ?>
        · <a href="<?= base_url('pages/verify.php') ?>">Verify ID</a>
      <?php endif; ?>
    </p>

    <?php if (!empty($me['profile_photo'])): ?>
      <div class="current-img">
        <div class="thumb mini"><img src="<?= e(upload_url($me['profile_photo'])) ?>" alt="<?= e($me['name']) ?>"></div>
        <span class="fine">Current profile photo</span>
      </div>
    <?php endif; ?>

    <label>Full name <input name="name" value="<?= e($me['name']) ?>" maxlength="100" required></label>
    <label>Phone number <input name="phone" value="<?= e($me['phone'] ?? '') ?>" maxlength="20" placeholder="09XX-XXX-XXXX"></label>
    <label>Profile photo <input type="file" name="profile_photo" accept="image/jpeg,image/png,image/webp"></label>
    <button class="btn">Save profile</button>
  </form>

  <form method="post" class="form panel">
    <h2>Change password</h2>
    <input type="hidden" name="csrf" value="<?= csrf_token() ?>">
    <input type="hidden" name="section" value="password">

    <label>Current password <input type="password" name="current_password" required></label>
    <label>New password <input type="password" name="new_password" minlength="8" required></label>
    <label>Confirm new password <input type="password" name="confirm_password" minlength="8" required></label>
    <button class="btn ghost">Update password</button>
  </form>
</div>

<?php require __DIR__ . '/../includes/footer.php'; ?>