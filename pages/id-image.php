<?php
// Serves a private ID photo. Only admins, or the person who uploaded it, may view it.
require __DIR__ . '/../includes/auth.php';
require_login();

$st = $pdo->prepare('SELECT user_id, id_photo FROM id_verifications WHERE id = ?');
$st->execute([(int)($_GET['id'] ?? 0)]);
$row = $st->fetch();

if (!$row || (!is_admin() && (int)$row['user_id'] !== (int)current_user()['id'])) {
    http_response_code(404); exit('Not found.');
}
$file = dirname(__DIR__) . '/uploads/' . $row['id_photo'];
if (strpos($row['id_photo'], '..') !== false || !is_file($file)) { http_response_code(404); exit('Not found.'); }

header('Content-Type: ' . (new finfo(FILEINFO_MIME_TYPE))->file($file));
header('Cache-Control: private, no-store');
header('X-Content-Type-Options: nosniff');
readfile($file);
