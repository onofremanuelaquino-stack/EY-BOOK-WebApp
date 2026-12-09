<?php
if (session_status() === PHP_SESSION_NONE) {
    session_set_cookie_params(['httponly' => true, 'samesite' => 'Lax']);
    session_start();
}
require_once __DIR__ . '/../config/db.php';

function e($s) { return htmlspecialchars((string)$s, ENT_QUOTES, 'UTF-8'); }
function current_user() { return $_SESSION['user'] ?? null; }
function is_logged_in() { return isset($_SESSION['user']); }
function require_login() {
    if (!is_logged_in()) { header('Location: ' . base_url('pages/login.php')); exit; }
}
function is_admin() { return (current_user()['role'] ?? '') === 'admin'; }
function require_admin() {
    require_login();
    if (!is_admin()) { http_response_code(403); die('Admins only.'); }
}
// One-time message shown on the next page
function flash($msg = null, $type = 'success') {
    if ($msg !== null) { $_SESSION['flash'] = [$type, $msg]; return null; }
    $f = $_SESSION['flash'] ?? null; unset($_SESSION['flash']); return $f;
}
function camera_img($cam) {
    return $cam['image'] ? '<img src="' . e(base_url('assets/img/' . $cam['image'])) . '" alt="' . e($cam['brand'] . ' ' . $cam['model']) . '">'
                         : '<span class="ph">' . e($cam['brand']) . '</span>';
}
const CATEGORIES = ['DSLR','Mirrorless','Action','Film','Cinema','Lens','Drone'];
function base_url($path = '') {
    $root = rtrim(str_replace('\\', '/', dirname($_SERVER['SCRIPT_NAME'])), '/');
    $root = preg_replace('#/(pages|api)$#', '', $root);
    return $root . '/' . ltrim($path, '/');
}
function csrf_token() {
    if (empty($_SESSION['csrf'])) $_SESSION['csrf'] = bin2hex(random_bytes(16));
    return $_SESSION['csrf'];
}
function check_csrf() {
    if (!hash_equals($_SESSION['csrf'] ?? '', $_POST['csrf'] ?? '')) { http_response_code(400); die('Invalid request.'); }
}
