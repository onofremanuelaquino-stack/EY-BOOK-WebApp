<?php
// Usage at the top of any page:
//
//   <?php
//   $pageTitle = 'Select Date';     // browser tab title
//   $navActive = 'home';            // which bottom-nav icon is highlighted
//   $showNav   = true;              // false for login/signup pages
//   require_once __DIR__ . '/../includes/header.php';
//   ?>
//   ...your page HTML...
//   <?php require_once __DIR__ . '/../includes/footer.php'; ?>
//
// For pages inside pages/admin/ use '/../../includes/header.php'.

require_once __DIR__ . '/auth.php';

$pageTitle = $pageTitle ?? APP_NAME;
$navActive = $navActive ?? '';
$showNav   = $showNav ?? true;
$bodyClass = $bodyClass ?? '';
?>
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <title><?= e($pageTitle) ?> | <?= e(APP_NAME) ?></title>
  <meta name="theme-color" content="#6a0000">

  <!-- Bootstrap 5 + Bootstrap Icons (CDN) -->
  <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
  <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css" rel="stylesheet">

  <!-- Our theme (overrides Bootstrap colors) -->
  <link href="<?= url('assets/css/theme.css') ?>" rel="stylesheet">

  <!-- PWA (edge computing feature): uncomment once manifest.json exists -->
  <!-- <link rel="manifest" href="<?= url('manifest.json') ?>"> -->
</head>
<body class="<?= e($bodyClass) ?><?= $showNav ? ' has-nav' : '' ?>">
<main class="app-container">
<?= flash_render() ?>
