<?php
require __DIR__ . '/../includes/auth.php';
require_login();

$sessionUser = current_user() ?? [];
$userId = (int)($sessionUser['id'] ?? 0);

$u = null;
if (function_exists('fresh_user')) {
    $fetched = fresh_user(true);
    if (is_array($fetched) && !empty($fetched)) {
        $u = $fetched;
    }
}
if (!$u && $userId > 0) {
    $st = $pdo->prepare('SELECT * FROM users WHERE id = ? LIMIT 1');
    $st->execute([$userId]);
    $u = $st->fetch() ?: null;
}
if (!$u) {
    header('Location: ' . base_url('pages/login.php'));
    exit;
}

$error = '';
$currentPhoto = trim((string)($u['profile_photo'] ?? $u['avatar'] ?? ''));

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    check_csrf();

    if (isset($_POST['skip'])) {
        header('Location: ' . base_url('pages/verify.php'));
        exit;
    }

    try {
        $path = upload_image($_FILES['profile_photo'] ?? null, 'avatars');
        if (!$path) {
            throw new RuntimeException('Please choose or take a photo first.');
        }

        // Update whichever photo column exists in users
        $cols = $pdo->query('SHOW COLUMNS FROM users')->fetchAll(PDO::FETCH_COLUMN);
        if (in_array('profile_photo', $cols, true)) {
            $pdo->prepare('UPDATE users SET profile_photo = ? WHERE id = ?')->execute([$path, (int)$u['id']]);
        } elseif (in_array('avatar', $cols, true)) {
            $pdo->prepare('UPDATE users SET avatar = ? WHERE id = ?')->execute([$path, (int)$u['id']]);
        }

        if (isset($_SESSION['user']) && is_array($_SESSION['user'])) {
            $_SESSION['user']['profile_photo'] = $path;
        }

        flash('Profile photo updated!');
        header('Location: ' . base_url('pages/verify.php'));
        exit;
    } catch (Throwable $ex) {
        $error = $ex instanceof RuntimeException ? $ex->getMessage() : 'Could not upload photo.';
    }
}

$resolvedPhotoUrl = '';
if ($currentPhoto !== '') {
    if (preg_match('#^(https?://|data:|/)#i', $currentPhoto)) {
        $resolvedPhotoUrl = $currentPhoto;
    } elseif (function_exists('upload_url')) {
        $resolvedPhotoUrl = upload_url($currentPhoto);
    } else {
        $resolvedPhotoUrl = base_url('uploads/' . ltrim($currentPhoto, '/'));
    }
}

$defaultAvatar = 'data:image/svg+xml;charset=utf-8,' . rawurlencode(
    '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 100 100">'
    . '<rect width="100" height="100" fill="#dfe3ea"/>'
    . '<circle cx="50" cy="40" r="18" fill="#aab"/>'
    . '<ellipse cx="50" cy="85" rx="30" ry="22" fill="#aab"/>'
    . '</svg>'
);

$previewSrc = $resolvedPhotoUrl !== '' ? $resolvedPhotoUrl : $defaultAvatar;

$pageTitle = 'Add profile photo — EyBook';
require __DIR__ . '/../includes/header.php';
?>
<div class="narrow">
  <span class="eyebrow">EyBook</span>
  <h1>Add profile photo</h1>
  <p class="muted">Step 2 of 3. Your photo helps staff and other EyBook users recognize your account.</p>

  <?php if ($error): ?>
    <p class="alert" role="alert"><?= e($error) ?></p>
  <?php endif; ?>

  <img
    id="photo-preview"
    src="<?= e($previewSrc) ?>"
    alt="Profile preview"
    style="width:150px;height:150px;border-radius:50%;object-fit:cover;margin:1rem auto;display:block;"
  >

  <form method="post" enctype="multipart/form-data" class="form" id="photo-form">
    <input type="hidden" name="csrf" value="<?= csrf_token() ?>">
    <input type="file" id="gallery-input" name="profile_photo" accept="image/jpeg,image/png,image/webp" hidden>
    <input type="file" id="camera-input" accept="image/jpeg,image/png,image/webp" capture="user" hidden>

    <div class="two">
      <button type="button" class="btn ghost" id="btn-take-photo">Take photo</button>
      <button type="button" class="btn ghost" id="btn-choose-photo">Choose from photos</button>
    </div>

    <button type="submit" class="btn block" style="margin-top:12px;">Next</button>
  </form>

  <form method="post" class="center" style="margin-top:12px;">
    <input type="hidden" name="csrf" value="<?= csrf_token() ?>">
    <button type="submit" name="skip" value="1" class="link-btn">Skip for now</button>
  </form>
</div>

<script>
(function () {
  const galleryInput = document.getElementById('gallery-input');
  const cameraInput = document.getElementById('camera-input');
  const preview = document.getElementById('photo-preview');
  const btnChoose = document.getElementById('btn-choose-photo');
  const btnCamera = document.getElementById('btn-take-photo');

  function applyFile(file) {
    if (!file || !preview) return;
    preview.src = URL.createObjectURL(file);
  }

  btnChoose?.addEventListener('click', () => galleryInput?.click());
  btnCamera?.addEventListener('click', () => cameraInput?.click());

  galleryInput?.addEventListener('change', () => {
    if (galleryInput.files && galleryInput.files[0]) {
      applyFile(galleryInput.files[0]);
    }
  });

  cameraInput?.addEventListener('change', () => {
    const file = cameraInput.files && cameraInput.files[0];
    if (!file || !galleryInput) return;
    try {
      const dt = new DataTransfer();
      dt.items.add(file);
      galleryInput.files = dt.files;
    } catch (_) {}
    applyFile(file);
  });
})();
</script>
<?php require __DIR__ . '/../includes/footer.php'; ?>