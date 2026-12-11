<?php
require __DIR__ . '/../includes/auth.php';
$error = '';
$old = ['first' => '', 'last' => '', 'email' => '', 'phone' => ''];
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    check_csrf();
    $old['first'] = trim($_POST['first_name'] ?? '');
    $old['last']  = trim($_POST['last_name'] ?? '');
    $old['email'] = strtolower(trim($_POST['email'] ?? ''));
    $old['phone'] = preg_replace('/[\s-]/', '', $_POST['phone'] ?? '');
    $pw = $_POST['password'] ?? '';

    if ($old['first'] === '' || $old['last'] === '' || mb_strlen($old['first'] . $old['last']) > 95) {
        $error = 'Enter your first and last name.';
    } elseif (!filter_var($old['email'], FILTER_VALIDATE_EMAIL)) {
        $error = 'Enter a valid email address.';
    } elseif (!preg_match('/^(09|\+639)\d{9}$/', $old['phone'])) {
        $error = 'Enter a valid PH mobile number, like 09123456789.';
    } elseif (strlen($pw) < 8 || !preg_match('/\d/', $pw) || !preg_match('/[^A-Za-z0-9]/', $pw)) {
        $error = 'Password needs at least 8 characters, 1 number and 1 special character.';
    } else {
        $name = $old['first'] . ' ' . $old['last'];
        try {
            $pdo->prepare('INSERT INTO users (name, email, phone, password_hash) VALUES (?,?,?,?)')
                ->execute([$name, $old['email'], $old['phone'], password_hash($pw, PASSWORD_DEFAULT)]);
            session_regenerate_id(true);
            $_SESSION['user'] = ['id' => (int)$pdo->lastInsertId(), 'name' => $name, 'role' => 'customer'];
            header('Location: ' . base_url('pages/add-photo.php')); exit;
        } catch (PDOException $ex) {
            if ($ex->getCode() === '23000') $error = 'That email is already registered.';
            else throw $ex;
        }
    }
}
$pageTitle = 'Sign up';
require __DIR__ . '/../includes/header.php';
?>
<form method="post" class="form narrow">
  <h1>Create account</h1>
  <p class="muted">Step 1 of 3. Next you can add a photo and verify your ID.</p>
  <?php if ($error): ?><p class="alert" role="alert"><?= e($error) ?></p><?php endif; ?>
  <input type="hidden" name="csrf" value="<?= csrf_token() ?>">
  <div class="two">
    <label>First name <input name="first_name" value="<?= e($old['first']) ?>" maxlength="50" required></label>
    <label>Last name <input name="last_name" value="<?= e($old['last']) ?>" maxlength="50" required></label>
  </div>
  <label>Email <input type="email" name="email" value="<?= e($old['email']) ?>" autocomplete="email" required></label>
  <label>Phone number <input type="tel" name="phone" value="<?= e($old['phone']) ?>" autocomplete="tel" placeholder="09123456789" required></label>
  <label>Password <input type="password" id="password" name="password" autocomplete="new-password" minlength="8" required></label>
  <ul id="pw-rules" class="muted fine" style="list-style:none;padding:0;margin:0 0 .75rem">
    <li data-rule="length">○ At least 8 characters</li>
    <li data-rule="number">○ At least 1 number</li>
    <li data-rule="special">○ At least 1 special character (!@#$)</li>
  </ul>
  <button class="btn block">Next</button>
  <p class="muted center">Have an account? <a href="<?= base_url('pages/login.php') ?>">Log in</a></p>
</form>
<script>
(function () {
  var pw = document.getElementById('password'), items = document.querySelectorAll('#pw-rules li');
  var tests = { length: function (v) { return v.length >= 8; }, number: function (v) { return /\d/.test(v); },
                special: function (v) { return /[^A-Za-z0-9]/.test(v); } };
  pw.addEventListener('input', function () {
    items.forEach(function (li) {
      var ok = tests[li.dataset.rule](pw.value);
      li.textContent = (ok ? '✓ ' : '○ ') + li.textContent.slice(2);
      li.style.color = ok ? '#1fa35b' : '';
    });
  });
})();
</script>
<?php require __DIR__ . '/../includes/footer.php'; ?>
