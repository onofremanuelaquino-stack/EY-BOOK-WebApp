<?php
// Entry point: send people where they belong.
require_once __DIR__ . '/includes/auth.php';

$user = current_user();

if (!$user)                      redirect('pages/login.php');
if ($user['role'] === 'admin')   redirect('pages/admin/dashboard.php');
redirect('pages/home.php');
