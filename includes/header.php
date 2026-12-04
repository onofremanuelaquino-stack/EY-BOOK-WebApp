<?php require_once __DIR__ . '/auth.php'; $u = current_user(); ?>
<!doctype html>
<html lang="en">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <title><?= e($pageTitle ?? 'EyBook — Camera Rental') ?></title>
  <link rel="preconnect" href="https://fonts.googleapis.com"><link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;600;700;800&display=swap" rel="stylesheet">
  <link rel="stylesheet" href="<?= base_url('assets/css/styles.css') ?>">
</head>
<body>
<header class="nav">
  <a class="brand" href="<?= base_url('index.php') ?>"><span class="logo">EY</span> EyBook</a>
  <nav>
    <a href="<?= base_url('index.php') ?>">Cameras</a>
    <?php if ($u): ?>
      <a href="<?= base_url('pages/my-rentals.php') ?>">My Rentals</a>
      <a href="<?= base_url('pages/logout.php') ?>">Logout (<?= e($u['name']) ?>)</a>
    <?php else: ?>
      <a href="<?= base_url('pages/login.php') ?>">Login</a>
      <a class="btn" href="<?= base_url('pages/register.php') ?>">Sign up</a>
    <?php endif; ?>
  </nav>
</header>
<main class="container">
