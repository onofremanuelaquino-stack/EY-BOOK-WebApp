<?php
// Picks the right database automatically: XAMPP on your own computer, InfinityFree when online.
$isLocal = in_array(explode(':', $_SERVER['HTTP_HOST'] ?? 'localhost')[0], ['localhost', '127.0.0.1'], true);
if ($isLocal) {
    $host = 'localhost';
    $db   = 'camera_rental';
    $user = 'root';
    $pass = '';          // XAMPP default is empty
} else {
    // InfinityFree: copy these 4 values from Control Panel > MySQL Databases
    $host = 'sql111.infinityfree.com';
    $db   = 'if0_43679233_eybook';
    $user = 'if0_43679233';
    $pass = 'PASTE-PASSWORD-HERE';   // InfinityFree account page > MySQL Details > Password (Show)
}
$charset = 'utf8mb4';

$dsn = "mysql:host=$host;dbname=$db;charset=$charset";
$options = [
    PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
    PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
    PDO::ATTR_EMULATE_PREPARES   => false,
];

try {
    $pdo = new PDO($dsn, $user, $pass, $options);
} catch (PDOException $e) {
    die('Database connection failed.');
}