<?php
require __DIR__ . '/../includes/auth.php';

if (is_logged_in()) {
    header('Location: ' . base_url('index.php'));
    exit;
}

$ID_TYPES = [
    'Driver\'s License' => 'Driver\'s License',
    'National ID (PhilSys)' => 'National ID (PhilSys)',
    'Passport' => 'Passport',
    'Student ID' => 'Student ID',
    'Postal / UMID / Voter\'s ID' => 'Postal / UMID / Voter\'s ID',
];

$error = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    check_csrf();

    $firstName = trim($_POST['first_name'] ?? '');
    $lastName  = trim($_POST['last_name'] ?? '');
    $fullName  = trim($firstName . ' ' . $lastName);
    $email     = trim($_POST['email'] ?? '');
    $phone     = trim($_POST['phone'] ?? '');
    $password  = $_POST['password'] ?? '';
    $confirm   = $_POST['confirm_password'] ?? '';
    $idType    = trim($_POST['id_type'] ?? '');

    if ($firstName === '' || $lastName === '') {
        $error = 'Enter both your first name and last name.';
    } elseif ($email === '' || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $error = 'Enter a valid email address.';
    } elseif ($phone === '' || mb_strlen($phone) > 20) {
        $error = 'Enter a valid phone number.';
    } elseif (strlen($password) < 8) {
        $error = 'Password must be at least 8 characters.';
    } elseif ($password !== $confirm) {
        $error = 'Passwords do not match.';
    } elseif (!isset($ID_TYPES[$idType])) {
        $error = 'Select a valid ID type.';
    } elseif (empty($_FILES['id_photo']) || ($_FILES['id_photo']['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_NO_FILE) {
        $error = 'Upload a clear photo of your ID for verification.';
    } else {
        $chk = $pdo->prepare('SELECT id FROM users WHERE email = ? LIMIT 1');
        $chk->execute([$email]);
        if ($chk->fetchColumn()) {
            $error = 'That email is already registered.';
        } else {
            try {
                $idPath = upload_image($_FILES['id_photo'], 'ids');
                $hash   = password_hash($password, PASSWORD_DEFAULT);

                $pdo->beginTransaction();

                $pdo->prepare('INSERT INTO users (name, email, password_hash, role, phone, id_status) VALUES (?, ?, ?, ?, ?, ?)')
                    ->execute([$fullName, $email, $hash, 'customer', $phone, 'pending']);
                $userId = (int)$pdo->lastInsertId();

                $pdo->prepare('INSERT INTO id_verifications (user_id, id_type, id_photo, status) VALUES (?, ?, ?, ?)')
                    ->execute([$userId, $idType, $idPath, 'pending']);

                notify_admins(
                    'new_id_submission',
                    'NEW ID SUBMISSION',
                    $fullName . ' submitted a ' . $idType . ' for verification.',
                    'pages/admin-ids.php'
                );

                $pdo->commit();

                $_SESSION['user'] = [
                    'id'   => $userId,
                    'name' => $fullName,
                    'role' => 'customer',
                ];

                flash('Account created! Your ID was sent to the admin for verification.');
                header('Location: ' . base_url('index.php'));
                exit;
            } catch (Throwable $ex) {
                if ($pdo->inTransaction()) {
                    $pdo->rollBack();
                }
                if (!empty($idPath)) {
                    $fullFile = dirname(__DIR__) . '/uploads/' . $idPath;
                    if (is_file($fullFile)) {
                        @unlink($fullFile);
                    }
                }
                $error = $ex instanceof RuntimeException ? $ex->getMessage() : 'Could not complete registration.';
            }
        }
    }
}

$pageTitle = 'Sign Up — EyBook';
require __DIR__ . '/../includes/header.php';
?>
<div class="narrow">
  <span class="eyebrow">EyBook</span>
  <h1>Create account</h1>
  <p class="muted">Register and upload an ID so admins can verify your account for rentals.</p>

  <?php if ($error): ?>
    <p class="alert" role="alert"><?= e($error) ?></p>
  <?php endif; ?>

  <form method="post" enctype="multipart/form-data" class="form" style="margin-top:16px;">
    <input type="hidden" name="csrf" value="<?= csrf_token() ?>">

    <div class="two">
      <label>First name
        <input name="first_name" value="<?= e($_POST['first_name'] ?? '') ?>" maxlength="50" required>
      </label>
      <label>Last name
        <input name="last_name" value="<?= e($_POST['last_name'] ?? '') ?>" maxlength="50" required>
      </label>
    </div>

    <label>Email
      <input type="email" name="email" value="<?= e($_POST['email'] ?? '') ?>" maxlength="150" required>
    </label>

    <label>Phone number
      <input name="phone" value="<?= e($_POST['phone'] ?? '') ?>" maxlength="20" placeholder="09XX-XXX-XXXX" required>
    </label>

    <div class="two">
      <label>Password
        <input type="password" name="password" minlength="8" required>
      </label>
      <label>Confirm password
        <input type="password" name="confirm_password" minlength="8" required>
      </label>
    </div>

    <label>ID type
      <select name="id_type" required>
        <option value="">Select ID type</option>
        <?php foreach ($ID_TYPES as $val => $label): ?>
          <option value="<?= e($val) ?>" <?= (($_POST['id_type'] ?? '') === $val) ? 'selected' : '' ?>><?= e($label) ?></option>
        <?php endforeach; ?>
      </select>
    </label>

    <label>ID photo (JPG, PNG, or WEBP, max 5 MB)
      <input type="file" name="id_photo" accept="image/jpeg,image/png,image/webp" required>
    </label>

    <button class="btn block">Sign up &amp; submit ID</button>
  </form>

  <p class="fine center" style="margin-top:14px;">Already have an account? <a href="<?= base_url('pages/login.php') ?>">Log in</a></p>
</div>
<?php require __DIR__ . '/../includes/footer.php'; ?>