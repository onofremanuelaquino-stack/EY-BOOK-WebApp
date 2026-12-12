<?php
// AI rental assistant: answers questions and recommends gear from the live catalog using Google Gemini.
require __DIR__ . '/../includes/auth.php';
header('Content-Type: application/json; charset=utf-8');
// Any PHP crash below still answers in JSON, so the chat can show what went wrong
ini_set('display_errors', '0');
register_shutdown_function(function () {
    $err = error_get_last();
    if ($err && in_array($err['type'], [E_ERROR, E_PARSE, E_CORE_ERROR, E_COMPILE_ERROR], true)) {
        if (!headers_sent()) { http_response_code(500); header('Content-Type: application/json; charset=utf-8'); }
        echo json_encode(['reply' => 'AI server error: ' . $err['message'] . ' (line ' . $err['line'] . ')']);
    }
});
if (!function_exists('curl_init')) {
    http_response_code(500);
    echo json_encode(['reply' => 'AI server error: the PHP cURL extension is disabled on this host.']);
    exit;
}

if (!is_logged_in()) {
    http_response_code(401);
    echo json_encode(['reply' => 'Please log in to use the assistant.']);
    exit;
}

$aiConfig = __DIR__ . '/../config/ai.php';
if (!file_exists($aiConfig)) {
    echo json_encode(['reply' => 'AI is not configured yet. Copy config/ai.example.php to config/ai.php and add your API key.']);
    exit;
}
require $aiConfig;

if (!defined('GEMINI_API_KEY') || GEMINI_API_KEY === '' || GEMINI_API_KEY === 'YOUR_GOOGLE_AI_STUDIO_API_KEY') {
    http_response_code(500);
    echo json_encode(['reply' => 'Set your Google AI Studio API key in config/ai.php first.']);
    exit;
}

$model = (defined('GEMINI_MODEL') && GEMINI_MODEL !== '') ? GEMINI_MODEL : 'gemini-flash-latest';

// Accept a normal form field ("payload", used by the chat because free hosts' firewalls block JSON POSTs)
// or a raw JSON body (older clients, tests).
$rawInput = isset($_POST['payload']) ? (string)$_POST['payload'] : file_get_contents('php://input');
$in = json_decode($rawInput !== false ? $rawInput : '', true);
$rawHistory = is_array($in['messages'] ?? null) ? array_slice($in['messages'], -10) : [];

$messages = [];
foreach ($rawHistory as $m) {
    if (!is_array($m)) {
        continue;
    }
    $role = ($m['role'] ?? '') === 'assistant' ? 'assistant' : 'user';
    $text = mb_substr(trim((string)($m['content'] ?? '')), 0, 1000);
    if ($text !== '') {
        $messages[] = ['role' => $role, 'content' => $text];
    }
}

if (!$messages || end($messages)['role'] !== 'user') {
    http_response_code(400);
    echo json_encode(['reply' => 'Please type a question.']);
    exit;
}

// Simple rate limit: 20 requests per 10 minutes per session
$_SESSION['ai_hits'] = array_values(array_filter($_SESSION['ai_hits'] ?? [], fn($t) => (int)$t > time() - 600));
if (count($_SESSION['ai_hits']) >= 20) {
    http_response_code(429);
    echo json_encode(['reply' => 'Too many questions — please wait a few minutes.']);
    exit;
}
$_SESSION['ai_hits'][] = time();

// Load active catalog + tiered rates
$catalog = $pdo->query('
    SELECT id, brand, model, category, daily_rate, stock, description
    FROM cameras
    WHERE COALESCE(is_active, 1) = 1
    ORDER BY category, daily_rate
')->fetchAll();

$rateSt = $pdo->prepare('
    SELECT min_days, max_days, rate_per_day
    FROM camera_rates
    WHERE camera_id = ?
    ORDER BY min_days ASC
');

$lines = [];
foreach ($catalog as $c) {
    $rateSt->execute([(int)$c['id']]);
    $tiers = $rateSt->fetchAll();

    $rateInfo = 'PHP ' . number_format((float)$c['daily_rate'], 0) . '/day';
    if ($tiers) {
        $tierParts = [];
        foreach ($tiers as $t) {
            $min = (int)$t['min_days'];
            $max = $t['max_days'] !== null ? (int)$t['max_days'] : null;
            $span = $max !== null ? ($min === $max ? "{$min}d" : "{$min}-{$max}d") : "{$min}+d";
            $tierParts[] = $span . ' PHP ' . number_format((float)$t['rate_per_day'], 0) . '/day';
        }
        $rateInfo .= ' (' . implode(', ', $tierParts) . ')';
    }

    $desc = trim((string)($c['description'] ?? ''));
    $lines[] = "{$c['brand']} {$c['model']}, {$c['category']}, {$rateInfo}, " . (int)$c['stock'] . " unit(s)" . ($desc !== '' ? ": {$desc}" : '');
}

// Load active holds using schema's ACTIVE_HOLD_STATUSES
$holds = "'" . implode("','", ACTIVE_HOLD_STATUSES) . "'";
$booked = $pdo->query("
    SELECT c.brand, c.model, c.stock, r.qty, r.start_date, r.end_date, r.status
    FROM rentals r
    JOIN cameras c ON c.id = r.camera_id
    WHERE r.status IN ($holds)
      AND r.end_date >= CURDATE()
      AND r.start_date <= CURDATE() + INTERVAL 180 DAY
    ORDER BY c.brand, c.model, r.start_date
")->fetchAll();

$bookedLines = array_map(
    fn($b) => "{$b['brand']} {$b['model']} (stock " . (int)$b['stock'] . "): " . (int)$b['qty'] . " unit(s) held {$b['start_date']} to {$b['end_date']}",
    $booked
);

$pickupStart = setting('pickup_start', '08:00');
$pickupEnd   = setting('pickup_end', '18:00');
$downPct     = setting('downpayment_percent', '50');
$lateFee     = setting('late_fee_per_hour', '50');

$system = "You are the friendly rental assistant for EyBook, a camera rental shop in the Philippines. "
    . "Today is " . date('l, F j, Y') . ". "
    . "Pickup window: {$pickupStart} to {$pickupEnd}. Downpayment: {$downPct}%. Late fee: PHP {$lateFee}/hour. "
    . "Availability: an item is free on a date if total held units covering that date (start and end inclusive) is less than its stock. "
    . "Items not listed have no holds and are free. Dates without a year mean the next upcoming one. Current holds:\n"
    . ($bookedLines ? implode("\n", $bookedLines) : '(none)')
    . "\nWhen you say an item is free, add that it is confirmed only when the customer books it. "
    . "Help customers pick gear for their shoot and budget, explain rental basics, and estimate costs. "
    . "Only recommend items from this catalog, and mention the item name and price:\n" . implode("\n", $lines)
    . "\n\nTo rent, customers log in, open the item and choose dates; rentals start as pending until staff approve. "
    . "Keep answers short (under 120 words). Write plain text only: no markdown, no asterisks, no item numbers like #1, no square brackets. Write prices like ₱1,800/day. If asked something unrelated to cameras or rentals, politely steer back.";

$contents = array_map(fn($m) => [
    'role'  => $m['role'] === 'assistant' ? 'model' : 'user',
    'parts' => [['text' => $m['content']]],
], $messages);

$url = 'https://generativelanguage.googleapis.com/v1beta/models/' . rawurlencode($model) . ':generateContent';

$ch = curl_init($url);
curl_setopt_array($ch, [
    CURLOPT_RETURNTRANSFER => true,
    CURLOPT_POST           => true,
    CURLOPT_TIMEOUT        => 30,
    CURLOPT_HTTPHEADER     => [
        'Content-Type: application/json',
        'X-goog-api-key: ' . GEMINI_API_KEY,
    ],
    CURLOPT_POSTFIELDS     => json_encode([
        'systemInstruction' => ['parts' => [['text' => $system]]],
        'contents'          => $contents,
        'generationConfig'  => ['maxOutputTokens' => 800],
    ]),
]);

$res = curl_exec($ch);
$curlErr = curl_error($ch);
$code = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
curl_close($ch);

if ($res === false || $curlErr !== '') {
    error_log('Gemini cURL error: ' . $curlErr);
    http_response_code(502);
    echo json_encode(['reply' => 'The AI assistant is unavailable right now. Please try again later.']);
    exit;
}

$data = json_decode($res, true);
$parts = $data['candidates'][0]['content']['parts'] ?? [];
$reply = trim(implode('', array_map(fn($p) => $p['text'] ?? '', $parts)));

if ($code === 429) {
    http_response_code(429);
    echo json_encode(['reply' => 'The free AI limit was reached. Please try again in a minute.']);
    exit;
}

if ($code === 400 || $code === 401 || $code === 403) {
    error_log('Gemini key/config error ' . $code . ': ' . $res);
    http_response_code(502);
    echo json_encode(['reply' => 'The AI key was rejected by Google (error ' . $code . '). The site owner needs to put a new Gemini API key in config/ai.php.']);
    exit;
}

if ($code < 200 || $code >= 300 || $reply === '') {
    error_log('Gemini error ' . $code . ': ' . $res);
    http_response_code(502);
    echo json_encode(['reply' => 'The AI assistant is unavailable right now. Please try again later.']);
    exit;
}

echo json_encode(['reply' => $reply]);