<?php
// Include this at the top of EVERY page (header.php already does it).
require_once __DIR__ . '/../config/app.php';
require_once __DIR__ . '/../config/db.php';   // gives you $pdo

if (session_status() === PHP_SESSION_NONE) {
    session_set_cookie_params([
        'httponly' => true,
        'samesite' => 'Lax',
        'secure'   => !empty($_SERVER['HTTPS']),
    ]);
    session_start();
}

/* ---------- helpers ---------- */

// Escape output. Use on EVERYTHING user-supplied:  <?= e($name) ?>
function e($value): string {
    return htmlspecialchars((string)$value, ENT_QUOTES, 'UTF-8');
}

function redirect(string $path): void {
    header('Location: ' . BASE_URL . '/' . ltrim($path, '/'));
    exit;
}

function url(string $path = ''): string {
    return BASE_URL . '/' . ltrim($path, '/');
}

/* ---------- auth ---------- */

function is_logged_in(): bool {
    return !empty($_SESSION['user_id']);
}

// Returns the logged-in user's row (cached per request), or null.
function current_user(): ?array {
    global $pdo;
    static $user = false;
    if ($user !== false) return $user;
    if (!is_logged_in()) return $user = null;

    $stmt = $pdo->prepare('SELECT id, first_name, last_name, email, phone, role, profile_photo, id_status
                           FROM users WHERE id = ?');
    $stmt->execute([$_SESSION['user_id']]);
    $user = $stmt->fetch() ?: null;
    if (!$user) { session_destroy(); }
    return $user;
}

// Call right after a successful password check.
function login_user(int $userId): void {
    session_regenerate_id(true);
    $_SESSION['user_id'] = $userId;
}

function logout_user(): void {
    $_SESSION = [];
    session_destroy();
}

function require_login(): array {
    $user = current_user();
    if (!$user) redirect('pages/login.php');
    return $user;
}

function require_admin(): array {
    $user = require_login();
    if ($user['role'] !== 'admin') {
        http_response_code(403);
        redirect('pages/home.php');
    }
    return $user;
}

// Customers must have a verified ID before booking.
function require_verified(): array {
    $user = require_login();
    if ($user['id_status'] !== 'verified') redirect('pages/verify.php');
    return $user;
}

/* ---------- CSRF (put the field in every POST form) ---------- */

function csrf_token(): string {
    if (empty($_SESSION['csrf'])) $_SESSION['csrf'] = bin2hex(random_bytes(32));
    return $_SESSION['csrf'];
}

// In a form:  <?= csrf_field() ?>
function csrf_field(): string {
    return '<input type="hidden" name="csrf" value="' . e(csrf_token()) . '">';
}

// At the top of any POST handler:  csrf_check();
// For fetch() calls, send the token in the POST body as "csrf".
function csrf_check(): void {
    $sent = $_POST['csrf'] ?? '';
    if (!hash_equals($_SESSION['csrf'] ?? '', $sent)) {
        http_response_code(419);
        exit('Invalid or expired form. Please go back and try again.');
    }
}

/* ---------- flash messages ---------- */

function flash(string $type, string $msg): void {
    $_SESSION['flash'][] = ['type' => $type, 'msg' => $msg]; // success, danger, warning, info
}

function flash_render(): string {
    $out = '';
    foreach ($_SESSION['flash'] ?? [] as $f) {
        $out .= '<div class="alert alert-' . e($f['type']) . ' alert-dismissible fade show" role="alert">'
              . e($f['msg'])
              . '<button type="button" class="btn-close" data-bs-dismiss="alert"></button></div>';
    }
    unset($_SESSION['flash']);
    return $out;
}

/* ---------- JSON helper for api/ files ---------- */

function json_out(array $data, int $code = 200): void {
    http_response_code($code);
    header('Content-Type: application/json');
    echo json_encode($data);
    exit;
}

/* ---------- image upload ---------- */

// $file = $_FILES['photo'];  $subdir = 'profiles' | 'ids' | 'reviews' | 'proofs' | 'cameras'
// Returns the relative path to store in the DB (e.g. "profiles/ab12.jpg"),
// or null if nothing was uploaded. Throws RuntimeException on a bad file.
function upload_image(array $file, string $subdir): ?string {
    if (($file['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_NO_FILE) return null;
    if ($file['error'] !== UPLOAD_ERR_OK)  throw new RuntimeException('Upload failed. Please try again.');
    if ($file['size'] > MAX_UPLOAD_BYTES)  throw new RuntimeException('File is too large (max 5 MB).');

    $allowed = ['image/jpeg' => 'jpg', 'image/png' => 'png', 'image/webp' => 'webp'];
    $mime = (new finfo(FILEINFO_MIME_TYPE))->file($file['tmp_name']);
    if (!isset($allowed[$mime])) throw new RuntimeException('Only JPG, PNG, or WEBP images are allowed.');

    $dir = UPLOAD_DIR . '/' . $subdir;
    if (!is_dir($dir)) mkdir($dir, 0755, true);

    $name = bin2hex(random_bytes(12)) . '.' . $allowed[$mime];
    if (!move_uploaded_file($file['tmp_name'], $dir . '/' . $name)) {
        throw new RuntimeException('Could not save the file.');
    }
    return $subdir . '/' . $name;
}

// Turn a stored path into a URL:  <img src="<?= upload_url($user['profile_photo']) ?>">
function upload_url(?string $path): string {
    return $path ? UPLOAD_URL . '/' . $path : url('assets/img/default-avatar.png');
}
