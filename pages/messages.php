<?php
require __DIR__ . '/../includes/auth.php';
require_login();

$me = current_user();
$myId = (int)$me['id'];
$isAdmin = is_admin();

// Determine peer user
$peerId = (int)($_GET['user'] ?? $_POST['receiver_id'] ?? 0);
$rentalId = (int)($_GET['rental_id'] ?? $_POST['rental_id'] ?? 0) ?: null;

if (!$isAdmin) {
    // Customer chats with admin (first admin user if none specified)
    if ($peerId <= 0) {
        $peerId = (int)$pdo->query("SELECT id FROM users WHERE role = 'admin' ORDER BY id ASC LIMIT 1")->fetchColumn();
    } else {
        $chk = $pdo->prepare("SELECT id FROM users WHERE id = ? AND role = 'admin'");
        $chk->execute([$peerId]);
        if (!$chk->fetchColumn()) {
            $peerId = (int)$pdo->query("SELECT id FROM users WHERE role = 'admin' ORDER BY id ASC LIMIT 1")->fetchColumn();
        }
    }
}

$error = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    check_csrf();
    $body = trim($_POST['body'] ?? '');
    $targetId = (int)($_POST['receiver_id'] ?? 0);
    $rId = (int)($_POST['rental_id'] ?? 0) ?: null;

    if ($targetId <= 0 || $targetId === $myId) {
        $error = 'Select a valid recipient.';
    } elseif ($body === '') {
        $error = 'Type a message before sending.';
    } elseif (mb_strlen($body) > 2000) {
        $error = 'Message is too long (max 2,000 characters).';
    } else {
        $uCheck = $pdo->prepare('SELECT id, name, role FROM users WHERE id = ?');
        $uCheck->execute([$targetId]);
        $recipient = $uCheck->fetch();
        if (!$recipient) {
            $error = 'Recipient not found.';
        } elseif (!$isAdmin && $recipient['role'] !== 'admin') {
            $error = 'You can only message the EyBook team.';   // stops customer-to-customer messages
        } else {
            if ($rId !== null) {
                // The linked rental must belong to the customer in this conversation
                $rCheck = $pdo->prepare('SELECT id FROM rentals WHERE id = ? AND user_id = ?');
                $rCheck->execute([$rId, $isAdmin ? $targetId : $myId]);
                if (!$rCheck->fetchColumn()) $rId = null;
            }
            $pdo->prepare('INSERT INTO messages (rental_id, sender_id, receiver_id, body) VALUES (?,?,?,?)')
                ->execute([$rId, $myId, $targetId, $body]);
            notify(
                $targetId,
                'new_message',
                'NEW MESSAGE',
                $me['name'] . ': ' . mb_strimwidth($body, 0, 90, '…'),
                'pages/messages.php?user=' . $myId . ($rId ? '&rental_id=' . $rId : '')
            );
            flash('Message sent.');
            header('Location: ' . base_url('pages/messages.php?user=' . $targetId . ($rId ? '&rental_id=' . $rId : '')));
            exit;
        }
    }
    $peerId = $targetId;
    $rentalId = $rId;
}

// Conversations list (for admin: all users who messaged or are customers; for customer: admins)
if ($isAdmin) {
    $convSt = $pdo->prepare("
        SELECT u.id, u.name, u.email,
               (SELECT m2.body FROM messages m2
                WHERE (m2.sender_id = u.id AND m2.receiver_id = ?) OR (m2.sender_id = ? AND m2.receiver_id = u.id)
                ORDER BY m2.created_at DESC, m2.id DESC LIMIT 1) AS last_body,
               (SELECT m2.created_at FROM messages m2
                WHERE (m2.sender_id = u.id AND m2.receiver_id = ?) OR (m2.sender_id = ? AND m2.receiver_id = u.id)
                ORDER BY m2.created_at DESC, m2.id DESC LIMIT 1) AS last_at,
               (SELECT COUNT(*) FROM messages m3
                WHERE m3.sender_id = u.id AND m3.receiver_id = ? AND m3.is_read = 0) AS unread
        FROM users u
        WHERE u.id != ? AND (u.role = 'customer' OR EXISTS (
            SELECT 1 FROM messages m4 WHERE m4.sender_id = u.id OR m4.receiver_id = u.id
        ))
        ORDER BY last_at IS NULL, last_at DESC, u.name ASC
    ");
    $convSt->execute([$myId, $myId, $myId, $myId, $myId, $myId]);
    $conversations = $convSt->fetchAll();
    if ($peerId <= 0 && $conversations) {
        $peerId = (int)$conversations[0]['id'];
    }
} else {
    $admSt = $pdo->query("SELECT id, name, email FROM users WHERE role = 'admin' ORDER BY id ASC");
    $conversations = $admSt->fetchAll();
}

$peer = null;
if ($peerId > 0) {
    $pSt = $pdo->prepare('SELECT id, name, email, role FROM users WHERE id = ?');
    $pSt->execute([$peerId]);
    $peer = $pSt->fetch() ?: null;
}

$thread = [];
if ($peer) {
    $pdo->prepare('UPDATE messages SET is_read = 1 WHERE sender_id = ? AND receiver_id = ? AND is_read = 0')
        ->execute([$peer['id'], $myId]);

    $mSt = $pdo->prepare("
        SELECT m.*, s.name AS sender_name, c.brand, c.model
        FROM messages m
        JOIN users s ON s.id = m.sender_id
        LEFT JOIN rentals r ON r.id = m.rental_id
        LEFT JOIN cameras c ON c.id = r.camera_id
        WHERE (m.sender_id = ? AND m.receiver_id = ?) OR (m.sender_id = ? AND m.receiver_id = ?)
        ORDER BY m.created_at ASC, m.id ASC
    ");
    $mSt->execute([$myId, $peer['id'], $peer['id'], $myId]);
    $thread = $mSt->fetchAll();
}

// Optional rental selector for context
$rentSt = $isAdmin
    ? $pdo->query("SELECT r.id, c.brand, c.model, u.name AS borrower, r.start_date, r.end_date
                   FROM rentals r JOIN cameras c ON c.id = r.camera_id JOIN users u ON u.id = r.user_id
                   ORDER BY r.id DESC LIMIT 50")
    : $pdo->prepare("SELECT r.id, c.brand, c.model, r.start_date, r.end_date
                     FROM rentals r JOIN cameras c ON c.id = r.camera_id
                     WHERE r.user_id = ? ORDER BY r.id DESC LIMIT 30");
if (!$isAdmin) $rentSt->execute([$myId]);
$myRentals = $rentSt->fetchAll();

$pageTitle = 'Messages';
require __DIR__ . '/../includes/header.php';
?>
<div class="admin-head">
  <div>
    <span class="eyebrow">Direct chat</span>
    <h1>Messages</h1>
  </div>
</div>

<?php if ($f = flash()): ?>
  <p class="<?= $f[0] === 'error' ? 'alert' : 'success' ?>" role="<?= $f[0] === 'error' ? 'alert' : 'status' ?>"><?= e($f[1]) ?></p>
<?php endif; ?>
<?php if ($error): ?>
  <p class="alert" role="alert"><?= e($error) ?></p>
<?php endif; ?>

<div class="admin-grid">
  <div class="panel">
    <h2><?= $isAdmin ? 'Conversations' : 'Support / Admin' ?></h2>
    <?php if (!$conversations): ?>
      <p class="fine">No contacts available yet.</p>
    <?php else: ?>
      <div class="form">
        <?php foreach ($conversations as $c): ?>
          <a class="card" style="padding:10px 12px;<?= ($peer && (int)$c['id'] === (int)$peer['id']) ? 'border-color:var(--maroon);background:var(--maroon-soft);' : '' ?>"
             href="<?= base_url('pages/messages.php?user=' . (int)$c['id']) ?>">
            <div class="row">
              <strong><?= e($c['name']) ?></strong>
              <?php if (!empty($c['unread'])): ?>
                <span class="status pending"><?= (int)$c['unread'] ?> new</span>
              <?php endif; ?>
            </div>
            <?php if (!empty($c['last_body'])): ?>
              <p style="margin:4px 0 0;"><?= e($c['last_body']) ?></p>
            <?php endif; ?>
          </a>
        <?php endforeach; ?>
      </div>
    <?php endif; ?>
  </div>

  <div class="panel">
    <?php if (!$peer): ?>
      <p class="muted">Select a conversation to start chatting.</p>
    <?php else: ?>
      <div class="row" style="padding-bottom:12px;border-bottom:1px solid var(--line);margin-bottom:14px;">
        <div>
          <h2 style="margin:0;"><?= e($peer['name']) ?></h2>
          <small class="fine"><?= e($peer['email']) ?></small>
        </div>
      </div>

      <div class="ai-log" style="position:static;height:340px;border-radius:14px;border:1px solid var(--line);margin-bottom:14px;">
        <?php if (!$thread): ?>
          <p class="fine center" style="margin:auto;">No messages yet. Say hello below.</p>
        <?php else: ?>
          <?php foreach ($thread as $m): $mine = ((int)$m['sender_id'] === $myId); ?>
            <div class="msg <?= $mine ? 'user' : 'bot' ?>">
              <?php if (!empty($m['brand'])): ?>
                <div style="font-size:.72rem;opacity:.8;margin-bottom:2px;">Re: <?= e($m['brand'] . ' ' . $m['model']) ?> #<?= (int)$m['rental_id'] ?></div>
              <?php endif; ?>
              <div><?= e($m['body']) ?></div>
              <div style="font-size:.7rem;opacity:.7;margin-top:4px;text-align:right;"><?= e(date('M j g:i A', strtotime($m['created_at']))) ?></div>
            </div>
          <?php endforeach; ?>
        <?php endif; ?>
      </div>

      <form method="post" class="form">
        <input type="hidden" name="csrf" value="<?= csrf_token() ?>">
        <input type="hidden" name="receiver_id" value="<?= (int)$peer['id'] ?>">
        <?php if ($myRentals): ?>
          <label>Related booking (optional)
            <select name="rental_id">
              <option value="">General message</option>
              <?php foreach ($myRentals as $r): ?>
                <option value="<?= (int)$r['id'] ?>" <?= $rentalId === (int)$r['id'] ? 'selected' : '' ?>>
                  #<?= (int)$r['id'] ?> — <?= e($r['brand'] . ' ' . $r['model']) ?> (<?= e($r['start_date'] . ' to ' . $r['end_date']) ?>)
                </option>
              <?php endforeach; ?>
            </select>
          </label>
        <?php endif; ?>
        <label>Message
          <textarea name="body" rows="2" placeholder="Write a message…" required></textarea>
        </label>
        <button class="btn">Send message</button>
      </form>
    <?php endif; ?>
  </div>
</div>

<?php require __DIR__ . '/../includes/footer.php'; ?>   