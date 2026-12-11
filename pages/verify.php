<?php
require __DIR__ . '/../includes/auth.php';
require_login();
$u = fresh_user();
if (is_admin() || $u['id_status'] === 'verified') { header('Location: ' . base_url('index.php')); exit; }

$idTypes = ["Driver's License", 'Student ID', 'Passport', 'National ID (PhilSys)', 'UMID', 'Other government ID'];
$error = '';

$st = $pdo->prepare('SELECT remarks FROM id_verifications WHERE user_id = ? AND status = "rejected" ORDER BY id DESC LIMIT 1');
$st->execute([$u['id']]);
$rejectedRemark = $st->fetchColumn();

if ($_SERVER['REQUEST_METHOD'] === 'POST' && $u['id_status'] !== 'pending') {
    check_csrf();
    try {
        $idType = $_POST['id_type'] ?? '';
        if (!in_array($idType, $idTypes, true)) throw new RuntimeException('Select an ID type.');
        $path = upload_image($_FILES['id_photo'] ?? null, 'ids');
        if (!$path) throw new RuntimeException('Upload a photo of the front of your ID.');

        $pdo->beginTransaction();
        $pdo->prepare('INSERT INTO id_verifications (user_id, id_type, id_photo) VALUES (?,?,?)')
            ->execute([$u['id'], $idType, $path]);
        $pdo->prepare("UPDATE users SET id_status = 'pending' WHERE id = ?")->execute([$u['id']]);
        notify_admins('new_id_submission', 'NEW ID SUBMISSION', $u['name'] . ' submitted an ID for verification.', 'pages/admin-ids.php');
        $pdo->commit();

        flash('ID submitted! We will review it shortly.');
        header('Location: ' . base_url('index.php')); exit;
    } catch (RuntimeException $ex) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        $error = $ex->getMessage();
    }
}
$pageTitle = 'Verify your identity';
require __DIR__ . '/../includes/header.php';
?>
<div class="form narrow">
  <h1>Verify your identity</h1>
  <p class="muted">Step 3 of 3. Upload an official ID to enable camera rentals on your account.</p>

  <?php if ($u['id_status'] === 'pending'): ?>
    <p class="panel">Your ID is being reviewed. You'll get a notification once it's approved.</p>
    <a class="btn block" href="<?= base_url('index.php') ?>">Browse gear</a>
  <?php else: ?>
    <?php if ($u['id_status'] === 'rejected'): ?>
      <p class="alert" role="alert">Your last ID was rejected<?= $rejectedRemark ? ': ' . e($rejectedRemark) : '' ?>. Please upload a clearer photo.</p>
    <?php endif; ?>
    <?php if ($error): ?><p class="alert" role="alert"><?= e($error) ?></p><?php endif; ?>
    <form method="post" enctype="multipart/form-data" class="form">
      <input type="hidden" name="csrf" value="<?= csrf_token() ?>">
      <label>ID type
        <select name="id_type" required>
          <?php foreach ($idTypes as $t): ?><option><?= e($t) ?></option><?php endforeach; ?>
        </select>
      </label>
      <label>Front side of ID <input type="file" name="id_photo" accept="image/*" required></label>
      <p class="fine">Make sure all details and your face are clear. Government or school IDs only, not blurry, cut off or expired. JPG, PNG or WEBP, max 5 MB. Only our staff can view your ID.</p>
      <button class="btn block">Submit for verification</button>
    </form>
    <p class="muted center"><a href="<?= base_url('index.php') ?>">Do this later</a></p>
  <?php endif; ?>
</div>
<?php require __DIR__ . '/../includes/footer.php'; ?>
