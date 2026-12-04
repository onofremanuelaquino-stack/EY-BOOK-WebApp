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
$cats = ['DSLR','Mirrorless','Action','Film','Cinema','Lens','Drone'];
?>
<section class="hero">
  <h1>Welcome to EyBook!</h1>
  <p class="sub">Rent pro cameras and gear by the day.</p>
  <p class="hint">Not sure what to rent? Ask our AI assistant (bottom right).</p>
  <form class="search" method="get">
    <input name="q" value="<?= e($q) ?>" placeholder="Search brand or model">
    <select name="category">
      <option value="">All categories</option>
      <?php foreach ($cats as $c): ?><option <?= $c === $cat ? 'selected' : '' ?>><?= $c ?></option><?php endforeach; ?>
    </select>
    <button class="btn">Search</button>
  </form>
</section>

<section class="grid">
  <?php if (!$cameras): ?><p>No gear found.</p><?php endif; ?>
  <?php foreach ($cameras as $c): ?>
    <article class="card">
      <div class="thumb"><?= $c['image'] ? '<img src="' . e(base_url('assets/img/' . $c['image'])) . '" alt="">' : '<span class="ph">' . e($c['brand']) . '</span>' ?></div>
      <span class="tag"><?= e($c['category']) ?></span>
      <h3><?= e($c['brand'] . ' ' . $c['model']) ?></h3>
      <p><?= e($c['description']) ?></p>
      <div class="row">
        <strong>₱<?= number_format($c['daily_rate'], 2) ?>/day</strong>
        <a class="btn" href="<?= base_url('pages/camera.php?id=' . $c['id']) ?>">Rent</a>
      </div>
    </article>
  <?php endforeach; ?>
</section>
<?php require __DIR__ . '/includes/footer.php'; ?>
