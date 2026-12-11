<?php
require __DIR__ . '/../includes/auth.php';
require_login();
$u = fresh_user();
$error = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    check_csrf();
    try {
        $path = upload_image($_FILES['photo'] ?? null, 'profiles');   // null if nothing chosen
        if ($path) {
            $pdo->prepare('UPDATE users SET profile_photo = ? WHERE id = ?')->execute([$path, $u['id']]);
        }
        header('Location: ' . base_url('pages/verify.php')); exit;
    } catch (RuntimeException $ex) {
        $error = $ex->getMessage();
    }
}
$pageTitle = 'Add profile photo';
require __DIR__ . '/../includes/header.php';
?>
<form method="post" enctype="multipart/form-data" class="form narrow center">
  <h1>Add profile photo</h1>
  <p class="muted">Step 2 of 3. Your photo is visible to other EyBook users so they know it's you.</p>
  <?php if ($error): ?><p class="alert" role="alert"><?= e($error) ?></p><?php endif; ?>
  <input type="hidden" name="csrf" value="<?= csrf_token() ?>">

  <img id="photo-preview" alt="Profile preview"
       src="<?= $u['profile_photo'] ? e(upload_url($u['profile_photo'])) : 'data:image/svg+xml,%3Csvg xmlns=%27http://www.w3.org/2000/svg%27 viewBox=%270 0 100 100%27%3E%3Crect width=%27100%27 height=%27100%27 fill=%27%23dfe3ea%27/%3E%3Ccircle cx=%2750%27 cy=%2740%27 r=%2718%27 fill=%27%23aab%27/%3E%3Cellipse cx=%2750%27 cy=%2785%27 rx=%2730%27 ry=%2722%27 fill=%27%23aab%27/%3E%3C/svg%3E' ?>"
       style="width:150px;height:150px;border-radius:50%;object-fit:cover;margin:1rem auto;display:block">

  <input type="file" id="photo-input" name="photo" accept="image/*" hidden>
  <p>
    <button type="button" class="btn ghost" data-pick="camera">Take photo</button>
    <button type="button" class="btn ghost" data-pick="gallery">Choose from photos</button>
  </p>
  <button class="btn block">Next</button>
  <p class="muted center"><a href="<?= base_url('pages/verify.php') ?>">Skip for now</a></p>
</form>
<script>
(function () {
  var input = document.getElementById('photo-input'), img = document.getElementById('photo-preview');
  document.querySelectorAll('[data-pick]').forEach(function (b) {
    b.addEventListener('click', function () {
      if (b.dataset.pick === 'camera') input.setAttribute('capture', 'user'); else input.removeAttribute('capture');
      input.click();
    });
  });
  input.addEventListener('change', function () { if (input.files[0]) img.src = URL.createObjectURL(input.files[0]); });
})();
</script>
<?php require __DIR__ . '/../includes/footer.php'; ?>
