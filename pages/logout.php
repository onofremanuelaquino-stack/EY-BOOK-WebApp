<?php
require __DIR__ . '/../includes/auth.php';
session_destroy();
header('Location: ' . base_url('index.php'));
