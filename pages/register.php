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
  <?php if ($error): ?><p class="alert"><?= e($error) ?></p><?php endif; ?>
  <input type="hidden" name="csrf" value="<?= csrf_token() ?>">
  <label>Name <input name="name" required></label>
  <label>Email <input type="email" name="email" required></label>
  <label>Password <input type="password" name="password" minlength="8" required></label>
  <button class="btn">Sign up</button>
</form>
<?php require __DIR__ . '/../includes/footer.php'; ?>
