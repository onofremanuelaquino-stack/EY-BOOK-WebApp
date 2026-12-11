<?php
require __DIR__ . '/../includes/auth.php';
require_admin();

$error = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    check_csrf();
    $pickupStart = trim($_POST['pickup_start'] ?? '08:00');
    $pickupEnd   = trim($_POST['pickup_end'] ?? '18:00');
    $downPct     = $_POST['downpayment_percent'] ?? '50';
    $lateFee     = $_POST['late_fee_per_hour'] ?? '50';
    $deposit     = $_POST['security_deposit'] ?? '0';
    $terms       = trim($_POST['terms'] ?? '');

    if (!preg_match('/^\d{2}:\d{2}$/', $pickupStart) || !preg_match('/^\d{2}:\d{2}$/', $pickupEnd)) {
        $error = 'Enter pickup start and end times in HH:MM format (e.g. 08:00 and 18:00).';
    } elseif ((int)$pickupStart > (int)$pickupEnd) {
        $error = 'Pickup start hour must be on or before pickup end hour.';
    } elseif (!is_numeric($downPct) || $downPct < 0 || $downPct > 100) {
        $error = 'Downpayment percentage must be between 0 and 100.';
    } elseif (!is_numeric($lateFee) || $lateFee < 0 || !is_numeric($deposit) || $deposit < 0) {
        $error = 'Late fee and security deposit must be 0 or higher.';
    } else {
        $pairs = [
            'pickup_start'        => $pickupStart,
            'pickup_end'          => $pickupEnd,
            'downpayment_percent' => (string)(float)$downPct,
            'late_fee_per_hour'   => (string)(float)$lateFee,
            'security_deposit'    => (string)(float)$deposit,
            'terms'               => $terms,
        ];
        $up = $pdo->prepare('INSERT INTO settings (setting_key, setting_value) VALUES (?, ?)
                             ON DUPLICATE KEY UPDATE setting_value = VALUES(setting_value)');
        foreach ($pairs as $k => $v) {
            $up->execute([$k, $v]);
        }
        flash('Business and rental rules saved.');
        header('Location: ' . base_url('pages/admin-rules.php'));
        exit;
    }
}

$rules = [
    'pickup_start'        => setting('pickup_start', '08:00'),
    'pickup_end'          => setting('pickup_end', '18:00'),
    'downpayment_percent' => setting('downpayment_percent', '50'),
    'late_fee_per_hour'   => setting('late_fee_per_hour', '50'),
    'security_deposit'    => setting('security_deposit', '0'),
    'terms'               => setting('terms', ''),
];

$pageTitle = 'Admin — Business Rules';
require __DIR__ . '/../includes/header.php';
?>
<?php $adminTitle = 'Business Rules'; require __DIR__ . '/../includes/admin-nav.php'; ?>

<form method="post" class="form panel" style="max-width:720px;">
  <h2>Pickup hours, fees &amp; rental terms</h2>
  <?php if ($error): ?><p class="alert" role="alert"><?= e($error) ?></p><?php endif; ?>
  <input type="hidden" name="csrf" value="<?= csrf_token() ?>">

  <div class="two">
    <label>Pickup start time <input type="time" name="pickup_start" value="<?= e($rules['pickup_start']) ?>" required></label>
    <label>Pickup end time <input type="time" name="pickup_end" value="<?= e($rules['pickup_end']) ?>" required></label>
  </div>

  <div class="two">
    <label>Downpayment (%) <input type="number" name="downpayment_percent" min="0" max="100" step="0.5" value="<?= e($rules['downpayment_percent']) ?>" required></label>
    <label>Late fee per hour (₱) <input type="number" name="late_fee_per_hour" min="0" step="1" value="<?= e($rules['late_fee_per_hour']) ?>" required></label>
  </div>

  <label>Security deposit (₱) <input type="number" name="security_deposit" min="0" step="1" value="<?= e($rules['security_deposit']) ?>" required></label>
  <label>Terms of Rental Service <textarea name="terms" rows="6"><?= e($rules['terms']) ?></textarea></label>

  <button class="btn">Save rules</button>
</form>

<?php require __DIR__ . '/../includes/footer.php'; ?>