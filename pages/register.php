<?php
require __DIR__ . '/../includes/auth.php';
$error = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    check_csrf();
    $name = trim($_POST['name'] ?? ''); $email = trim($_POST['email'] ?? ''); $pw = $_POST['password'] ?? '';
    if ($name === '' || !filter_var($email, FILTER_VALIDATE_EMAIL) || strlen($pw) < 8) {
        $error = 'Enter your name, a valid email and a password of at least 8 characters.';
    } else {
        try {
            $pdo->prepare('INSERT INTO users (name, email, password_hash) VALUES (?,?,?)')
                ->execute([$name, $email, password_hash($pw, PASSWORD_DEFAULT)]);
            session_regenerate_id(true);
            $_SESSION['user'] = ['id' => $pdo->lastInsertId(), 'name' => $name, 'role' => 'customer'];
            header('Location: ' . base_url('index.php')); exit;
        } catch (PDOException $ex) { $error = 'That email is already registered.'; }
    }
}
$pageTitle = 'Sign up';
require __DIR__ . '/../includes/header.php';
?>
<form method="post" class="form narrow">
  <h1>Create account</h1>
  <p class="muted">It takes a few seconds — then you can book gear.</p>
  <?php if ($error): ?><p class="alert" role="alert"><?= e($error) ?></p><?php endif; ?>
  <input type="hidden" name="csrf" value="<?= csrf_token() ?>">
  <label>Name <input name="name" required></label>
  <label>Email <input type="email" name="email" autocomplete="email" required></label>
  <label>Password <input type="password" name="password" autocomplete="new-password" minlength="8" placeholder="At least 8 characters" required></label>
  <button class="btn block">Sign up</button>
  <p class="muted center">Have an account? <a href="<?= base_url('pages/login.php') ?>">Log in</a></p>
</form>
<?php require __DIR__ . '/../includes/footer.php'; ?>
