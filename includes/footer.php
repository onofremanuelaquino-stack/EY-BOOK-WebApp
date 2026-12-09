</main>

<?php
// Bottom nav, different per role. Edit the links as pages get built.
$user = current_user();
if (!empty($showNav) && $user):
    if ($user['role'] === 'admin') {
        $items = [
            'dashboard'     => ['pages/admin/dashboard.php',     'bi-house',        'Home'],
            'orders'        => ['pages/admin/orders.php',        'bi-bag',          'Orders'],
            'services'      => ['pages/admin/services.php',      'bi-camera',       'Services'],
            'notifications' => ['pages/admin/notifications.php', 'bi-bell',         'Alerts'],
            'settings'      => ['pages/admin/settings.php',      'bi-gear',         'Settings'],
        ];
    } else {
        $items = [
            'home'          => ['pages/home.php',          'bi-house',        'Home'],
            'transactions'  => ['pages/transactions.php',  'bi-arrow-left-right', 'Rentals'],
            'messages'      => ['pages/messages.php',      'bi-send',         'Messages'],
            'notifications' => ['pages/notifications.php', 'bi-bell',         'Alerts'],
            'account'       => ['pages/account.php',       'bi-person',       'Account'],
        ];
    }
?>
<nav class="bottom-nav" aria-label="Main navigation">
  <?php foreach ($items as $key => [$href, $icon, $label]): ?>
    <a href="<?= url($href) ?>"
       class="bottom-nav__item<?= ($navActive ?? '') === $key ? ' active' : '' ?>"
       aria-label="<?= e($label) ?>">
      <i class="bi <?= e($icon) ?>"></i>
    </a>
  <?php endforeach; ?>
</nav>
<?php endif; ?>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
<script>
  // Available to every page's JS (for fetch POSTs to api/ files)
  window.APP = { base: <?= json_encode(BASE_URL) ?>, csrf: <?= json_encode(csrf_token()) ?> };
</script>
<?php foreach (($extraScripts ?? []) as $src): ?>
<script src="<?= e($src) ?>"></script>
<?php endforeach; ?>
</body>
</html>
