<?php
require __DIR__ . '/config/db.php';
echo 'Connected to database: ' . $pdo->query('SELECT DATABASE()')->fetchColumn() . "\n";
echo 'cameras columns: ';
try { echo implode(', ', $pdo->query('SHOW COLUMNS FROM cameras')->fetchAll(PDO::FETCH_COLUMN)); }
catch (Exception $e) { echo 'no cameras table'; }
echo "\nTables: " . implode(', ', $pdo->query('SHOW TABLES')->fetchAll(PDO::FETCH_COLUMN));