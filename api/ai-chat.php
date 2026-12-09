<?php
// AI rental assistant: answers questions and recommends gear from the live catalog using Google Gemini.
require __DIR__ . '/../includes/auth.php';
header('Content-Type: application/json');
if (!is_logged_in()) { http_response_code(401); echo json_encode(['reply' => 'Please log in to use the assistant.']); exit; }

$aiConfig = __DIR__ . '/../config/ai.php';
if (!file_exists($aiConfig)) { echo json_encode(['reply' => 'AI is not configured yet. Copy config/ai.example.php to config/ai.php and add your API key.']); exit; }
require $aiConfig;

$in = json_decode(file_get_contents('php://input'), true);
$history = is_array($in['messages'] ?? null) ? array_slice($in['messages'], -10) : [];
$messages = [];
foreach ($history as $m) {
    $role = ($m['role'] ?? '') === 'assistant' ? 'assistant' : 'user';
    $text = mb_substr(trim((string)($m['content'] ?? '')), 0, 1000);
    if ($text !== '') $messages[] = ['role' => $role, 'content' => $text];
}
if (!$messages || end($messages)['role'] !== 'user') { http_response_code(400); echo json_encode(['reply' => 'Please type a question.']); exit; }

// Simple rate limit: 20 requests per 10 minutes per session
$_SESSION['ai_hits'] = array_filter($_SESSION['ai_hits'] ?? [], fn($t) => $t > time() - 600);
if (count($_SESSION['ai_hits']) >= 20) { http_response_code(429); echo json_encode(['reply' => 'Too many questions — please wait a few minutes.']); exit; }
$_SESSION['ai_hits'][] = time();

$catalog = $pdo->query('SELECT id, brand, model, category, daily_rate, stock, description FROM cameras ORDER BY category, daily_rate')->fetchAll();
$lines = array_map(fn($c) => "#{$c['id']} {$c['brand']} {$c['model']} [{$c['category']}] PHP {$c['daily_rate']}/day, {$c['stock']} unit(s): {$c['description']}", $catalog);

// Upcoming bookings (same rule as pages/camera.php: pending/approved/out rentals hold a unit)
$booked = $pdo->query("SELECT c.brand, c.model, c.stock, r.start_date, r.end_date FROM rentals r JOIN cameras c ON c.id = r.camera_id
    WHERE r.status IN ('pending','approved','out') AND r.end_date >= CURDATE() AND r.start_date <= CURDATE() + INTERVAL 180 DAY
    ORDER BY c.brand, c.model, r.start_date")->fetchAll();
$bookedLines = array_map(fn($b) => "{$b['brand']} {$b['model']} (stock {$b['stock']}): 1 unit booked {$b['start_date']} to {$b['end_date']}", $booked);

$system = "You are the friendly rental assistant for EyBook, a camera rental shop in the Philippines. "
    . "Today is " . date('l, F j, Y') . ". "
    . "Availability: an item is free on a date if the number of bookings below covering that date (start and end inclusive) is less than its stock. "
    . "Items not listed have no bookings and are free. Dates without a year mean the next upcoming one. Current bookings:\n"
    . ($bookedLines ? implode("\n", $bookedLines) : '(none)')
    . "\nWhen you say an item is free, add that it is confirmed only when the customer books it. "
    . "Help customers pick gear for their shoot and budget, explain rental basics, and estimate costs (daily rate x number of days, inclusive). "
    . "Only recommend items from this catalog, and mention the item name and price:\n" . implode("\n", $lines)
    . "\n\nTo rent, customers log in, open the item and choose dates; rentals start as 'pending' until staff approve. "
    . "Keep answers short (under 120 words). Write plain text only: no markdown, no asterisks, no item numbers like #1, no square brackets. Write prices like ₱1,800/day. If asked something unrelated to cameras or rentals, politely steer back.";

// Gemini uses "model" instead of "assistant" for the AI's turns
$contents = array_map(fn($m) => [
    'role' => $m['role'] === 'assistant' ? 'model' : 'user',
    'parts' => [['text' => $m['content']]],
], $messages);

$url = 'https://generativelanguage.googleapis.com/v1beta/models/' . rawurlencode(GEMINI_MODEL) . ':generateContent';
$ch = curl_init($url);
curl_setopt_array($ch, [
    CURLOPT_RETURNTRANSFER => true,
    CURLOPT_POST => true,
    CURLOPT_TIMEOUT => 30,
    CURLOPT_HTTPHEADER => [
        'Content-Type: application/json',
        'x-goog-api-key: ' . GEMINI_API_KEY,
    ],
    CURLOPT_POSTFIELDS => json_encode([
        'system_instruction' => ['parts' => [['text' => $system]]],
        'contents' => $contents,
        'generationConfig' => ['maxOutputTokens' => 800, 'temperature' => 0.7],
    ]),
]);
$res = curl_exec($ch);
$code = curl_getinfo($ch, CURLINFO_HTTP_CODE);
curl_close($ch);

$data = json_decode($res ?: '', true);
$parts = $data['candidates'][0]['content']['parts'] ?? [];
$reply = trim(implode('', array_map(fn($p) => $p['text'] ?? '', $parts)));
if ($code === 429) {
    http_response_code(429);
    echo json_encode(['reply' => 'The free AI limit was reached. Please try again in a minute.']);
    exit;
}
if ($code !== 200 || $reply === '') {
    error_log('Gemini error ' . $code . ': ' . $res);
    http_response_code(502);
    echo json_encode(['reply' => 'The AI assistant is unavailable right now. Please try again later.']);
    exit;
}
echo json_encode(['reply' => $reply]);
