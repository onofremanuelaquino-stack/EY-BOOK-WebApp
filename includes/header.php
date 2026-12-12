<?php require_once __DIR__ . '/auth.php';
$u = current_user();
$here = basename($_SERVER['SCRIPT_NAME']);
function nav_on($files) {
    global $here;
    return in_array($here, (array)$files, true) ? ' class="on"' : '';
}
$unreadNotifs = 0;
if ($u) {
    $nSt = $pdo->prepare('SELECT COUNT(*) FROM notifications WHERE user_id = ? AND is_read = 0');
    $nSt->execute([(int)$u['id']]);
    $unreadNotifs = (int)$nSt->fetchColumn();
}
$isAdmin = (($u['role'] ?? '') === 'admin');
?>
<!doctype html>
<html lang="en">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <title><?= e($pageTitle ?? 'EyBook — Camera Rental') ?></title>
  <link rel="preconnect" href="https://fonts.googleapis.com">
  <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700;800&family=Playfair+Display:ital,wght@1,700&display=swap" rel="stylesheet">
  <link rel="stylesheet" href="<?= base_url('assets/css/styles.css') ?>?v=<?= filemtime(__DIR__ . '/../assets/css/styles.css') ?>">
</head>
<body>
<a class="skip" href="#main">Skip to content</a>
<header class="nav">
  <a class="brand" href="<?= base_url('index.php') ?>">
    <img class="logo" src="<?= base_url('assets/img/eycam_logo.png') ?>" alt="" width="38" height="38">
    <span>EyBook</span>
  </a>

  <button type="button" class="nav-burger" id="nav-burger" aria-label="Toggle menu" aria-expanded="false" aria-controls="site-drawer">
    <svg viewBox="0 0 24 24" width="22" height="22" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round">
      <line x1="3" y1="6" x2="21" y2="6"/>
      <line x1="3" y1="12" x2="21" y2="12"/>
      <line x1="3" y1="18" x2="21" y2="18"/>
    </svg>
  </button>

  <nav id="site-drawer" aria-label="Primary navigation">
    <div class="drawer-head">
      <strong>EyBook Menu</strong>
      <button type="button" class="drawer-close" id="drawer-close" aria-label="Close menu">&times;</button>
    </div>

    <a<?= nav_on(['index.php', 'camera.php']) ?> href="<?= base_url('index.php') ?>">Cameras</a>
    <a<?= nav_on('calendar.php') ?> href="<?= base_url('pages/calendar.php') ?>">Availability</a>

    <?php if ($u): ?>
      <a<?= nav_on('my-rentals.php') ?> href="<?= base_url('pages/my-rentals.php') ?>">My Rentals</a>
      <a<?= nav_on('messages.php') ?> href="<?= base_url('pages/messages.php') ?>">Messages</a>
      <a<?= nav_on('notifications.php') ?> href="<?= base_url('pages/notifications.php') ?>">Notifications<?= $unreadNotifs > 0 ? ' (' . $unreadNotifs . ')' : '' ?></a>
      <a<?= nav_on('settings.php') ?> href="<?= base_url('pages/settings.php') ?>">Settings</a>

      <?php if ($isAdmin): ?>
        <div class="drawer-sep">Admin</div>
        <a<?= nav_on('admin-dashboard.php') ?> href="<?= base_url('pages/admin-dashboard.php') ?>">Dashboard</a>
        <a<?= nav_on('admin.php') ?> href="<?= base_url('pages/admin.php') ?>">Manage Rentals</a>
        <a<?= nav_on('admin-cameras.php') ?> href="<?= base_url('pages/admin-cameras.php') ?>">Manage Cameras</a>
        <a<?= nav_on('admin-users.php') ?> href="<?= base_url('pages/admin-users.php') ?>">Manage Users</a>
        <a<?= nav_on('admin-ids.php') ?> href="<?= base_url('pages/admin-ids.php') ?>">ID Verifications</a>
        <a<?= nav_on('admin-calendar.php') ?> href="<?= base_url('pages/admin-calendar.php') ?>">Schedule</a>
        <a<?= nav_on('admin-rules.php') ?> href="<?= base_url('pages/admin-rules.php') ?>">Rental Rules</a>
      <?php endif; ?>

      <div class="drawer-foot">
        <span class="who"><?= e($u['name']) ?></span>
        <a class="btn small" href="<?= base_url('pages/logout.php') ?>">Log out</a>
      </div>
    <?php else: ?>
      <div class="drawer-foot">
        <a<?= nav_on('login.php') ?> href="<?= base_url('pages/login.php') ?>">Log in</a>
        <a class="btn" href="<?= base_url('pages/register.php') ?>">Sign up</a>
      </div>
    <?php endif; ?>
  </nav>
</header>
<div class="nav-backdrop" id="nav-backdrop" hidden></div>
<main class="container" id="main" tabindex="-1">