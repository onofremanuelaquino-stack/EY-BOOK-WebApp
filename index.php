<?php
$pageTitle = 'EyBook — Rent Cameras & Gear';
require __DIR__ . '/includes/header.php';

$q = trim($_GET['q'] ?? '');
$cat = $_GET['category'] ?? '';
$sql = 'SELECT * FROM cameras WHERE 1';
$params = [];
// Every word must appear somewhere in brand, model, category or description
foreach (preg_split('/\s+/', $q, -1, PREG_SPLIT_NO_EMPTY) as $word) {
    $sql .= " AND CONCAT_WS(' ', brand, model, category, description) LIKE ?";
    $params[] = '%' . $word . '%';
}
if ($cat !== '') { $sql .= ' AND category = ?'; $params[] = $cat; }
$stmt = $pdo->prepare($sql . ' ORDER BY brand, model');
$stmt->execute($params);
$cameras = $stmt->fetchAll();
?>
<section class="hero">
  <div class="hero-text">
    <span class="eyebrow">Camera &amp; gear rental</span>
    <h1>Shoot with pro gear,<br><em>rent it by the day.</em></h1>
    <p class="sub">Cameras, lenses, drones and more — book online, pick up, and create.</p>
    <form class="search" method="get">
      <input name="q" value="<?= e($q) ?>" placeholder="Search brand or model" aria-label="Search">
      <select name="category" aria-label="Category">
        <option value="">All categories</option>
        <?php foreach (CATEGORIES as $c): ?><option <?= $c === $cat ? 'selected' : '' ?>><?= $c ?></option><?php endforeach; ?>
      </select>
      <button class="btn">Search</button>
    </form>
    <?php if (is_logged_in()): ?><p class="hint">Not sure what to rent? Tap <strong>Ask EyBook</strong> at the bottom right.</p><?php else: ?><p class="hint">Not sure what to rent? <a href="<?= base_url('pages/login.php') ?>">Log in</a> to ask our AI assistant.</p><?php endif; ?>
  </div>
  <div class="hero-art"><img src="<?= base_url('assets/img/hero-camera.png') ?>" alt="" width="330" height="330" fetchpriority="high"></div>
</section>

<ul class="perks" aria-label="How renting works">
  <li><span class="perk-ic"><svg viewBox="0 0 24 24" width="22" height="22" aria-hidden="true" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><rect x="3" y="4" width="18" height="18" rx="2"/><path d="M16 2v4M8 2v4M3 10h18"/></svg></span><div><strong>Book online</strong><small>Pick dates, see the total instantly</small></div></li>
  <li><span class="perk-ic"><svg viewBox="0 0 24 24" width="22" height="22" aria-hidden="true" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M12 22s8-4 8-10V5l-8-3-8 3v7c0 6 8 10 8 10z"/><path d="M9 12l2 2 4-4"/></svg></span><div><strong>Staff-checked gear</strong><small>Every unit tested before pickup</small></div></li>
  <li><span class="perk-ic"><svg viewBox="0 0 24 24" width="22" height="22" aria-hidden="true" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><rect x="2" y="6" width="20" height="12" rx="2"/><circle cx="12" cy="12" r="2"/><path d="M6 12h.01M18 12h.01"/></svg></span><div><strong>Pay at pickup</strong><small>No card needed to reserve</small></div></li>
</ul>

<nav class="chips" aria-label="Categories">
  <a class="<?= $cat === '' ? 'on' : '' ?>"<?= $cat === '' ? ' aria-current="page"' : '' ?> href="<?= base_url('index.php' . ($q !== '' ? '?q=' . urlencode($q) : '')) ?>">All</a>
  <?php foreach (CATEGORIES as $c): ?>
    <a class="<?= $c === $cat ? 'on' : '' ?>"<?= $c === $cat ? ' aria-current="page"' : '' ?> href="<?= base_url('index.php?' . http_build_query(array_filter(['q' => $q, 'category' => $c]))) ?>"><?= $c ?></a>
  <?php endforeach; ?>
</nav>

<div class="results-head">
  <h2><?= $q !== '' || $cat !== '' ? 'Results' : 'All gear' ?></h2>
  <span aria-live="polite"><?= count($cameras) ?> item<?= count($cameras) === 1 ? '' : 's' ?></span>
</div>

<section class="grid">
  <?php if (!$cameras): ?>
    <div class="empty">
      <strong>No gear found.</strong>
      <p>Try another word or category.</p>
      <a class="btn ghost" href="<?= base_url('index.php') ?>">Show all gear</a>
    </div>
  <?php endif; ?>
  <?php foreach ($cameras as $c): $out = $c['stock'] < 1; ?>
    <a class="card<?= $out ? ' is-out' : '' ?>" href="<?= base_url('pages/camera.php?id=' . $c['id']) ?>">
      <div class="thumb"><?= camera_img($c) ?><span class="badge <?= $out ? 'off' : '' ?>"><?= $out ? 'Unavailable' : (int)$c['stock'] . ' in stock' ?></span></div>
      <span class="tag"><?= e($c['category']) ?></span>
      <h3><?= e($c['brand'] . ' ' . $c['model']) ?></h3>
      <p><?= e($c['description']) ?></p>
      <div class="row">
        <span class="price">₱<?= number_format($c['daily_rate'], 0) ?><small>/day</small></span>
        <span class="btn small<?= $out ? ' ghost' : '' ?>"><?= $out ? 'View' : 'Rent' ?></span>
      </div>
    </a>
  <?php endforeach; ?>
</section>
<?php require __DIR__ . '/includes/footer.php'; ?>
<?php
// Entry point: send people where they belong.
require_once __DIR__ . '/includes/auth.php';

$user = current_user();

if (!$user)                      redirect('pages/login.php');
if ($user['role'] === 'admin')   redirect('pages/admin/dashboard.php');
redirect('pages/home.php');
