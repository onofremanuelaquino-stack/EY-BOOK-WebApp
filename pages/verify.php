<?php
require __DIR__ . '/../includes/auth.php';
require_login();

$sessionUser = current_user() ?? [];
$userId = (int)($sessionUser['id'] ?? 0);

$verifyUser = null;
if ($userId > 0) {
    $st = $pdo->prepare('SELECT id, name, email, role, id_status FROM users WHERE id = ? LIMIT 1');
    $st->execute([$userId]);
    $verifyUser = $st->fetch() ?: null;
}

if (!$verifyUser) {
    header('Location: ' . base_url('pages/login.php'));
    exit;
}

$verifyId   = (int)($verifyUser['id'] ?? 0);
$verifyName = (string)($verifyUser['name'] ?? 'User');
$idStatus   = (string)($verifyUser['id_status'] ?? 'unverified');

if (is_admin() || $idStatus === 'verified') {
    header('Location: ' . base_url('index.php'));
    exit;
}

$idTypes = [
    "Driver's License",
    'Student ID',
    'Passport',
    'National ID (PhilSys)',
    'UMID',
    'Other government ID',
];
$error = '';

$remStmt = $pdo->prepare('SELECT remarks FROM id_verifications WHERE user_id = ? AND status = "rejected" ORDER BY id DESC LIMIT 1');
$remStmt->execute([$verifyId]);
$rejectedRemark = $remStmt->fetchColumn();

if ($_SERVER['REQUEST_METHOD'] === 'POST' && $idStatus !== 'pending') {
    check_csrf();
    $frontPath = null;
    $backPath  = null;

    try {
        $idType = trim((string)($_POST['id_type'] ?? ''));
        if (!in_array($idType, $idTypes, true)) {
            throw new RuntimeException('Select a valid ID type.');
        }

        $frontPath = upload_image($_FILES['id_photo'] ?? null, 'ids');
        if (!$frontPath) {
            throw new RuntimeException('Upload a clear photo of the front of your ID.');
        }

        $backPath = upload_image($_FILES['id_back_photo'] ?? null, 'ids');
        if (!$backPath) {
            throw new RuntimeException('Upload a clear photo of the back of your ID.');
        }

        $cols = $pdo->query('SHOW COLUMNS FROM id_verifications')->fetchAll(PDO::FETCH_COLUMN);
        $hasBackCol = in_array('id_back_photo', $cols, true);

        $pdo->beginTransaction();

        if ($hasBackCol) {
            $pdo->prepare('INSERT INTO id_verifications (user_id, id_type, id_photo, id_back_photo, status) VALUES (?, ?, ?, ?, ?)')
                ->execute([$verifyId, $idType, $frontPath, $backPath, 'pending']);
        } else {
            $pdo->prepare('INSERT INTO id_verifications (user_id, id_type, id_photo, status) VALUES (?, ?, ?, ?)')
                ->execute([$verifyId, $idType, $frontPath, 'pending']);
        }

        $pdo->prepare("UPDATE users SET id_status = 'pending' WHERE id = ?")
            ->execute([$verifyId]);

        notify_admins(
            'new_id_submission',
            'NEW ID SUBMISSION',
            $verifyName . ' submitted front and back photos of a ' . $idType . ' for verification.',
            'pages/admin-ids.php'
        );

        $pdo->commit();

        flash('Front and back ID photos submitted! We will review them shortly.');
        header('Location: ' . base_url('index.php'));
        exit;
    } catch (Throwable $ex) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        foreach ([$frontPath, $backPath] as $p) {
            if (is_string($p) && $p !== '') {
                $fullPath = dirname(__DIR__) . '/uploads/' . ltrim($p, '/');
                if (is_file($fullPath)) {
                    @unlink($fullPath);
                }
            }
        }
        $error = $ex instanceof RuntimeException ? $ex->getMessage() : 'Could not submit your ID right now.';
    }
}

$pageTitle = 'Verify your identity — EyBook';
require __DIR__ . '/../includes/header.php';
?>
<div class="narrow">
  <span class="eyebrow">EyBook</span>
  <h1>Verify your identity</h1>
  <p class="muted">Step 3 of 3. Upload both the front and back of an official ID to enable camera rentals on your account.</p>

  <?php if ($idStatus === 'pending'): ?>
    <p class="panel">Your ID is currently under review. You'll get a notification once an admin approves it.</p>
    <a class="btn block" href="<?= base_url('index.php') ?>">Browse gear</a>
  <?php else: ?>
    <?php if ($idStatus === 'rejected'): ?>
      <p class="alert" role="alert">
        Your last ID was rejected<?= $rejectedRemark ? ': ' . e($rejectedRemark) : '' ?>. Please upload clearer front and back photos.
      </p>
    <?php endif; ?>

    <?php if ($error): ?>
      <p class="alert" role="alert"><?= e($error) ?></p>
    <?php endif; ?>

    <form method="post" enctype="multipart/form-data" class="form" style="margin-top:16px;">
      <input type="hidden" name="csrf" value="<?= csrf_token() ?>">

      <label>ID type
        <select name="id_type" required>
          <?php foreach ($idTypes as $t): ?>
            <option value="<?= e($t) ?>" <?= (($_POST['id_type'] ?? '') === $t) ? 'selected' : '' ?>><?= e($t) ?></option>
          <?php endforeach; ?>
        </select>
      </label>

      <label>Front side of ID
        <input type="file" name="id_photo" accept="image/jpeg,image/png,image/webp" required>
      </label>

      <label>Back side of ID
        <input type="file" name="id_back_photo" accept="image/jpeg,image/png,image/webp" required>
      </label>

      <p class="fine">Make sure all details, signatures/barcodes, and your face are clear on both sides. Government or school IDs only, not blurry, cut off or expired. JPG, PNG or WEBP, max 5 MB. Only our staff can view your ID.</p>

      <button class="btn block">Submit for verification</button>
    </form>

    <p class="muted center" style="margin-top:14px;"><a href="<?= base_url('index.php') ?>">Do this later</a></p>
  <?php endif; ?>
</div>
<?php require __DIR__ . '/../includes/footer.php'; ?>