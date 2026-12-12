<?php
if (session_status() === PHP_SESSION_NONE) {
    session_set_cookie_params(['httponly' => true, 'samesite' => 'Lax']);
    session_start();
}
require_once __DIR__ . '/../config/db.php';
date_default_timezone_set('Asia/Manila');   // return times and late fees depend on one consistent timezone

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
const CATEGORIES = ['DSLR','Mirrorless','Action','Film','Cinema','Lens','Drone','Compact'];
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
    // Both must exist: an empty session token must never "match" an empty posted one
    $sess = $_SESSION['csrf'] ?? ''; $sent = $_POST['csrf'] ?? '';
    if ($sess === '' || !is_string($sent) || !hash_equals($sess, $sent)) { http_response_code(400); die('Invalid request.'); }
}

/* =====================================================
   NEW HELPERS (everything above is unchanged)
   ===================================================== */

// Set to false while testing if you don't want to verify IDs before booking.
const REQUIRE_ID_VERIFICATION = true;

// Rental statuses that occupy a unit (so they count against stock)
const ACTIVE_HOLD_STATUSES = ['pending', 'approved', 'out', 'overdue', 'return_requested'];

// The logged-in user's row from the DB (the session only keeps id/name/role).
// Gives you phone, profile_photo and id_status. Pass true to re-read after an UPDATE.
function fresh_user($refresh = false) {
    global $pdo;
    static $row = false;
    if ($row !== false && !$refresh) return $row;
    $u = current_user();
    if (!$u) return $row = null;
    $st = $pdo->prepare('SELECT id, name, email, phone, role, profile_photo, id_status FROM users WHERE id = ?');
    $st->execute([$u['id']]);
    return $row = ($st->fetch() ?: null);
}

// True if this user may book (admins always can).
function can_book() {
    if (!REQUIRE_ID_VERIFICATION || is_admin()) return true;
    $u = fresh_user();
    return $u && $u['id_status'] === 'verified';
}

function notify($userId, $type, $title, $body, $link = null) {
    global $pdo;
    $pdo->prepare('INSERT INTO notifications (user_id, type, title, body, link) VALUES (?,?,?,?,?)')
        ->execute([$userId, $type, $title, $body, $link]);
}
function notify_admins($type, $title, $body, $link = null) {
    global $pdo;
    $pdo->prepare("INSERT INTO notifications (user_id, type, title, body, link)
                   SELECT id, ?, ?, ?, ? FROM users WHERE role = 'admin'")
        ->execute([$type, $title, $body, $link]);
}

function setting($key, $default = '') {
    global $pdo;
    static $cache = null;
    if ($cache === null) {
        $cache = [];
        try { foreach ($pdo->query('SELECT setting_key, setting_value FROM settings') as $r) $cache[$r['setting_key']] = $r['setting_value']; }
        catch (PDOException $ex) { /* table missing: use defaults */ }
    }
    return $cache[$key] ?? $default;
}

// How many units of a camera are already reserved on each day of [$start, $end].
// Returns ['2026-08-22' => 1, '2026-08-23' => 2, ...]. A day is full when value >= cameras.stock.
function booked_per_day(PDO $pdo, $cameraId, $start, $end) {
    $holds = "'" . implode("','", ACTIVE_HOLD_STATUSES) . "'";
    $st = $pdo->prepare("SELECT start_date, end_date, qty FROM rentals
                         WHERE camera_id = ? AND status IN ($holds) AND start_date <= ? AND end_date >= ?");
    $st->execute([$cameraId, $end, $start]);
    $rentals = $st->fetchAll();

    $days = [];
    for ($d = new DateTime($start), $last = new DateTime($end); $d <= $last; $d->modify('+1 day')) {
        $key = $d->format('Y-m-d');
        $days[$key] = 0;
        foreach ($rentals as $r) {
            if ($r['start_date'] <= $key && $r['end_date'] >= $key) $days[$key] += (int)$r['qty'];
        }
    }
    return $days;
}

// Price per day for a rental length, from camera_rates tiers (falls back to cameras.daily_rate)
function rate_for_days(PDO $pdo, $camera, $days) {
    $st = $pdo->prepare('SELECT rate_per_day FROM camera_rates
                         WHERE camera_id = ? AND min_days <= ? AND (max_days IS NULL OR max_days >= ?)
                         ORDER BY min_days DESC LIMIT 1');
    $st->execute([$camera['id'], $days, $days]);
    $r = $st->fetchColumn();
    return $r !== false ? (float)$r : (float)$camera['daily_rate'];
}

// Save an uploaded image into uploads/<subdir>/ and return the path to store in the DB
// (e.g. "profiles/ab12cd.jpg"). Returns null if nothing was uploaded.
// Throws RuntimeException with a message that is safe to show the user.
function upload_image($file, $subdir) {
    if (!is_array($file) || ($file['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_NO_FILE) return null;
    if ($file['error'] !== UPLOAD_ERR_OK) throw new RuntimeException('Upload failed. Please try again.');
    if ($file['size'] > 5 * 1024 * 1024)  throw new RuntimeException('File is too large (max 5 MB).');

    $allowed = ['image/jpeg' => 'jpg', 'image/png' => 'png', 'image/webp' => 'webp'];
    $mime = (new finfo(FILEINFO_MIME_TYPE))->file($file['tmp_name']);
    if (!isset($allowed[$mime])) throw new RuntimeException('Only JPG, PNG or WEBP images are allowed.');

    $dir = dirname(__DIR__) . '/uploads/' . $subdir;
    if (!is_dir($dir) && !mkdir($dir, 0755, true)) throw new RuntimeException('Could not create the upload folder.');
    // IDs are private: block direct URL access (admins see them through pages/id-image.php)
    if ($subdir === 'ids' && !file_exists($dir . '/.htaccess')) {
        file_put_contents($dir . '/.htaccess', "Require all denied\n");
    }
    $name = bin2hex(random_bytes(12)) . '.' . $allowed[$mime];
    if (!is_uploaded_file($file['tmp_name']) || !move_uploaded_file($file['tmp_name'], $dir . '/' . $name)) {
        throw new RuntimeException('Could not save the file.');
    }
    return $subdir . '/' . $name;
}

// URL of an uploaded file (not for ids/, those go through pages/id-image.php)
function upload_url($path) {
    return $path ? base_url('uploads/' . $path) : '';
}

/* ---------- rental lifecycle helpers ---------- */

// Flip rentals that are past their return time from 'out' to 'overdue' and alert admin + customer once.
// Called at the top of the rentals pages, so no cron job is needed.
function refresh_overdue() {
    global $pdo;
    $st = $pdo->prepare("SELECT r.id, r.user_id, c.brand, c.model, u.name
                         FROM rentals r JOIN cameras c ON c.id = r.camera_id JOIN users u ON u.id = r.user_id
                         WHERE r.status = 'out' AND r.return_by IS NOT NULL AND r.return_by < ?");
    $st->execute([date('Y-m-d H:i:s')]);
    foreach ($st->fetchAll() as $r) {
        $up = $pdo->prepare("UPDATE rentals SET status = 'overdue' WHERE id = ? AND status = 'out'");
        $up->execute([$r['id']]);
        if ($up->rowCount()) {
            $what = $r['brand'] . ' ' . $r['model'];
            notify_admins('overdue_alert', 'OVERDUE ALERT', $what . ' rented by ' . $r['name'] . ' is past due for return.', 'pages/admin.php?show=overdue');
            notify($r['user_id'], 'overdue_alert', 'RENTAL OVERDUE', 'Please return the ' . $what . ' now. Late fees apply.', 'pages/my-rentals.php');
        }
    }
}

// Late fee = hours late (rounded up) x the admin's late fee per hour. $until defaults to now.
function late_fee_amount($returnBy, $until = null) {
    if (!$returnBy) return 0.0;
    $late = ($until ? strtotime($until) : time()) - strtotime($returnBy);
    return $late > 0 ? ceil($late / 3600) * (float)setting('late_fee_per_hour', '50') : 0.0;
}

// "return_requested" -> "Return requested"
function status_label($s) { return ucfirst(str_replace('_', ' ', $s)); }
