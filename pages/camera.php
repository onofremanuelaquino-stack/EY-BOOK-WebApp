<?php
require __DIR__ . '/../includes/auth.php';
require_login();
$stmt = $pdo->prepare('SELECT * FROM cameras WHERE id = ?');
$stmt->execute([(int)($_GET['id'] ?? 0)]);
$cam = $stmt->fetch();
if (!$cam) { http_response_code(404); die('Camera not found.'); }

$bookable = $cam['stock'] >= 1 && (int)($cam['is_active'] ?? 1) === 1;
$METHODS  = ['gcash' => 'GCash', 'cash_on_pickup' => 'Cash on pickup', 'bank_transfer' => 'Bank transfer'];

$rates = $pdo->prepare('SELECT min_days, max_days, rate_per_day FROM camera_rates WHERE camera_id = ? ORDER BY min_days');
$rates->execute([$cam['id']]);
$rates = $rates->fetchAll();

$incl = $pdo->prepare('SELECT item FROM camera_inclusions WHERE camera_id = ? ORDER BY id');
$incl->execute([$cam['id']]);
$incl = $incl->fetchAll(PDO::FETCH_COLUMN);

$addons = $pdo->query('SELECT id, name, price, price_type FROM addons WHERE is_active = 1 ORDER BY id')->fetchAll();
$flatAddons = []; $hourAddon = null;
foreach ($addons as $a) {
    if ($a['price_type'] === 'flat') $flatAddons[] = $a;
    elseif ($hourAddon === null)     $hourAddon = $a;
}

// Pickup hours from the admin's business settings
$pickupTimes = [];
for ($h = (int)setting('pickup_start', '08:00'); $h <= (int)setting('pickup_end', '18:00'); $h++) {
    $pickupTimes[sprintf('%02d:00:00', $h)] = date('g:i A', strtotime(sprintf('%02d:00', $h)));
}
$downPct = (float)setting('downpayment_percent', '50');

$error = '';
$allowedToBook = is_logged_in() && can_book();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    require_login();
    check_csrf();
    $start = $_POST['start_date'] ?? ''; $end = $_POST['end_date'] ?? '';
    $s  = DateTime::createFromFormat('!Y-m-d', $start);
    $en = DateTime::createFromFormat('!Y-m-d', $end);
    $qty    = (int)($_POST['qty'] ?? 1);
    $pickup = $_POST['pickup_time'] ?? '';
    $method = $_POST['payment_method'] ?? '';
    $extra  = $hourAddon ? (int)($_POST['extra_hours'] ?? 0) : 0;
    $days   = ($s && $en) ? max(1, (int)$s->diff($en)->days) : 0;   // 24-hour periods, e.g. Aug 22 to Aug 24 = 2 days

    if (!can_book()) {
        $error = 'Verify your ID before booking.';
    } elseif (!$bookable) {
        $error = 'This item is not available for rent right now.';
    } elseif (!$s || !$en || $s > $en || $s < new DateTime('today')) {
        $error = 'Please choose valid dates (start today or later, end on or after start).';
    } elseif ($days > 30) {
        $error = 'Rentals are limited to 30 days. Contact us for longer bookings.';
    } elseif ($qty < 1 || $qty > $cam['stock']) {
        $error = 'Choose how many units you need (1 to ' . (int)$cam['stock'] . ').';
    } elseif (!isset($pickupTimes[$pickup])) {
        $error = 'Choose a pickup time.';
    } elseif (!isset($METHODS[$method])) {
        $error = 'Choose a payment method.';
    } elseif ($extra < 0 || $extra > 24) {
        $error = 'Extra hours must be between 0 and 24.';
    } else {
        $pdo->beginTransaction();
        // Lock this camera's row so two people can't grab the last unit at the same moment
        $lock = $pdo->prepare('SELECT stock FROM cameras WHERE id = ? FOR UPDATE');
        $lock->execute([$cam['id']]);
        $stock = (int)$lock->fetchColumn();

        $peak = max(booked_per_day($pdo, $cam['id'], $start, $end));
        if ($peak + $qty > $stock) {
            $pdo->rollBack();
            $error = 'Sorry, not enough units are free for those dates. Try other dates or fewer units.';
        } else {
            $rate  = rate_for_days($pdo, $cam, $days);
            $total = $days * $rate * $qty;
            $lines = [];                                   // [addon_id, quantity, line price]
            foreach ($flatAddons as $a) {
                if (!empty($_POST['addon'][$a['id']])) { $lines[] = [$a['id'], 1, (float)$a['price']]; $total += (float)$a['price']; }
            }
            if ($hourAddon && $extra > 0) {
                $lines[] = [$hourAddon['id'], $extra, $extra * (float)$hourAddon['price']];
                $total  += $extra * (float)$hourAddon['price'];
            }
            $down     = round($total * $downPct / 100, 2);
            $returnBy = new DateTime("$end $pickup");
            if ($extra) $returnBy->modify("+$extra hours");

            $pdo->prepare('INSERT INTO rentals (user_id, camera_id, start_date, end_date, total, qty, pickup_time, return_by, rental_days, rate_per_day, extra_hours)
                           VALUES (?,?,?,?,?,?,?,?,?,?,?)')
                ->execute([current_user()['id'], $cam['id'], $start, $end, $total, $qty, $pickup, $returnBy->format('Y-m-d H:i:s'), $days, $rate, $extra]);
            $rentalId = (int)$pdo->lastInsertId();

            $ins = $pdo->prepare('INSERT INTO rental_addons (rental_id, addon_id, quantity, price) VALUES (?,?,?,?)');
            foreach ($lines as $l) $ins->execute([$rentalId, $l[0], $l[1], $l[2]]);

            $pdo->prepare('INSERT INTO payments (rental_id, method, total, downpayment, balance) VALUES (?,?,?,?,?)')
                ->execute([$rentalId, $method, $total, $down, $total - $down]);

            notify_admins('new_booking_request', 'NEW BOOKING REQUEST',
                current_user()['name'] . ' requested ' . $cam['brand'] . ' ' . $cam['model'] . ' for ' . $days . ' day' . ($days == 1 ? '' : 's') . '.',
                'pages/admin.php');
            $pdo->commit();
            header('Location: ' . base_url('pages/my-rentals.php?ok=1')); exit;
        }
    }
}

// Day-by-day usage for the next 90 days, so the page can warn about fully booked dates
$booked = booked_per_day($pdo, $cam['id'], date('Y-m-d'), date('Y-m-d', strtotime('+90 days')));
$booked = array_filter($booked);   // keep only days that have something booked

function old($k, $d = '') { return e($_POST[$k] ?? $d); }
$pageTitle = $cam['brand'] . ' ' . $cam['model'];
require __DIR__ . '/../includes/header.php';
?>
<a class="back" href="<?= base_url('index.php') ?>">← All gear</a>
<article class="detail">
  <div class="thumb big">
    <?= camera_img($cam) ?>
  </div>
  <div class="detail-info">
    <span class="tag"><?= e($cam['category']) ?></span>
    <h1><?= e($cam['brand'] . ' ' . $cam['model']) ?></h1>
    <p><?= e($cam['description']) ?></p>
    <div class="facts">
      <div><span>From</span><strong>₱<?= number_format($rates ? min(array_column($rates, 'rate_per_day')) : $cam['daily_rate'], 0) ?><small>/day</small></strong></div>
      <div><span>Units</span><strong><?= (int)$cam['stock'] ?></strong></div>
      <div><span>Category</span><strong><?= e($cam['category']) ?></strong></div>
    </div>

    <?php if ($rates): ?>
      <h3>Rates</h3>
      <ul class="fine">
        <?php foreach ($rates as $r):
          $min = (int)$r['min_days'];
          if ($r['max_days'] === null)            $label = $min . '+ days';
          elseif ((int)$r['max_days'] === $min)   $label = $min . ($min === 1 ? ' day' : ' days');
          else                                    $label = $min . '–' . (int)$r['max_days'] . ' days'; ?>
          <li><?= e($label) ?>: <strong>₱<?= number_format($r['rate_per_day'], 0) ?></strong>/day</li>
        <?php endforeach; ?>
      </ul>
    <?php endif; ?>
    <?php if ($incl): ?>
      <h3>Inclusions</h3>
      <ul class="fine"><?php foreach ($incl as $i): ?><li><?= e($i) ?></li><?php endforeach; ?></ul>
    <?php endif; ?>

    <?php if ($error): ?><p class="alert" role="alert"><?= e($error) ?></p><?php endif; ?>
    <?php if (!$bookable): ?>
      <p class="alert" role="alert">This item is not available for rent right now.</p>
    <?php elseif (!is_logged_in()): ?>
      <div class="panel"><p>Log in or create an account to book this item.</p><a class="btn" href="<?= base_url('pages/login.php') ?>">Log in to rent</a></div>
    <?php elseif (!$allowedToBook): ?>
      <div class="panel">
        <?php if ((fresh_user()['id_status'] ?? '') === 'pending'): ?>
          <p>Your ID is being reviewed. You can book once it's approved.</p>
        <?php else: ?>
          <p>Verify your ID to start renting.</p>
          <a class="btn" href="<?= base_url('pages/verify.php') ?>">Verify my ID</a>
        <?php endif; ?>
      </div>
    <?php else: ?>
      <form method="post" class="form panel" id="book-form">
        <input type="hidden" name="csrf" value="<?= csrf_token() ?>">
        <h3>Book this item</h3>
        <div class="two">
          <label>Start date <input type="date" name="start_date" min="<?= date('Y-m-d') ?>" value="<?= old('start_date') ?>" required></label>
          <label>End date <input type="date" name="end_date" min="<?= date('Y-m-d') ?>" value="<?= old('end_date') ?>" required></label>
        </div>
        <div class="two">
          <label>Units
            <select name="qty"><?php for ($i = 1; $i <= (int)$cam['stock']; $i++): ?>
              <option <?= (int)($_POST['qty'] ?? 1) === $i ? 'selected' : '' ?>><?= $i ?></option><?php endfor; ?></select></label>
          <label>Pickup time
            <select name="pickup_time"><?php foreach ($pickupTimes as $val => $label): ?>
              <option value="<?= e($val) ?>" <?= ($_POST['pickup_time'] ?? '09:00:00') === $val ? 'selected' : '' ?>><?= e($label) ?></option><?php endforeach; ?></select></label>
        </div>

        <?php if ($flatAddons || $hourAddon): ?><h4>Add-ons</h4><?php endif; ?>
        <?php foreach ($flatAddons as $a): ?>
          <label><input type="checkbox" name="addon[<?= (int)$a['id'] ?>]" value="1" data-price="<?= e($a['price']) ?>"
                 <?= !empty($_POST['addon'][$a['id']]) ? 'checked' : '' ?>> <?= e($a['name']) ?> (+₱<?= number_format($a['price'], 0) ?>)</label>
        <?php endforeach; ?>
        <?php if ($hourAddon): ?>
          <label><?= e($hourAddon['name']) ?> (+₱<?= number_format($hourAddon['price'], 0) ?>/hr)
            <input type="number" name="extra_hours" min="0" max="24" value="<?= old('extra_hours', '0') ?>" data-hour-price="<?= e($hourAddon['price']) ?>"></label>
        <?php endif; ?>

        <h4>Payment method</h4>
        <?php foreach ($METHODS as $val => $label): ?>
          <label><input type="radio" name="payment_method" value="<?= e($val) ?>" <?= ($_POST['payment_method'] ?? 'gcash') === $val ? 'checked' : '' ?>> <?= e($label) ?></label>
        <?php endforeach; ?>

        <p id="book-summary" aria-live="polite"></p>
        <?php if (is_admin()): ?><p><a href="<?= base_url('pages/admin-cameras.php?edit=' . $cam['id']) ?>#camera-form">Edit this camera</a></p><?php endif; ?>
        <button class="btn block">Request rental</button>
        <p class="fine">A <?= rtrim(rtrim(number_format($downPct, 1), '0'), '.') ?>% downpayment is due once staff approve your request. Requests stay pending until approved.</p>
      </form>
      <script>
      (function () {
        var form = document.getElementById('book-form'), out = document.getElementById('book-summary');
        var rates = <?= json_encode($rates) ?>, base = <?= json_encode((float)$cam['daily_rate']) ?>;
        var stock = <?= (int)$cam['stock'] ?>, booked = <?= json_encode((object)$booked) ?>, downPct = <?= json_encode($downPct) ?>;
        var peso = function (n) { return '₱' + n.toLocaleString('en-PH', { maximumFractionDigits: 2 }); };

        function rateFor(days) {
          for (var i = 0; i < rates.length; i++) {
            var r = rates[i];
            if (days >= +r.min_days && (r.max_days === null || days <= +r.max_days)) return +r.rate_per_day;
          }
          return base;
        }
        function update() {
          var s = form.start_date.value, e = form.end_date.value;
          if (!s || !e || e < s) { out.textContent = ''; return; }
          var d0 = new Date(s + 'T00:00:00'), d1 = new Date(e + 'T00:00:00');
          var days = Math.max(1, Math.round((d1 - d0) / 864e5)), qty = +form.qty.value, rate = rateFor(days);
          var total = days * rate * qty;
          form.querySelectorAll('input[data-price]:checked').forEach(function (c) { total += +c.dataset.price; });
          var hrs = form.querySelector('[data-hour-price]');
          if (hrs) total += (+hrs.value || 0) * +hrs.dataset.hourPrice;

          // warn if any day in the range can't fit this many units
          var clash = [];
          for (var d = new Date(d0); d <= d1; d.setDate(d.getDate() + 1)) {
            var key = d.toISOString().slice(0, 10), used = booked[key] || 0;
            if (used + qty > stock) clash.push(key);
          }
          out.innerHTML = '';
          var line = document.createElement('strong');
          line.textContent = days + ' day' + (days > 1 ? 's' : '') + ' × ' + peso(rate) + ' × ' + qty + ' unit' + (qty > 1 ? 's' : '') +
                             ' → Total ' + peso(total) + ' (downpayment ' + peso(total * downPct / 100) + ')';
          out.appendChild(line);
          if (clash.length) {
            var w = document.createElement('div');
            w.className = 'alert'; w.setAttribute('role', 'alert');
            w.textContent = 'Not enough units free on: ' + clash.slice(0, 5).join(', ') + (clash.length > 5 ? '…' : '') + '. Pick other dates or fewer units.';
            out.appendChild(w);
          }
        }
        form.addEventListener('input', update); form.addEventListener('change', update); update();
      })();
      </script>
    <?php endif; ?>
  </div>
</article>
<?php require __DIR__ . '/../includes/footer.php'; ?>
