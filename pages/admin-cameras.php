<?php
require __DIR__ . '/../includes/auth.php';
require_admin();

$imgDir = __DIR__ . '/../assets/img/';
$back = base_url('pages/admin-cameras.php');

// Save an uploaded photo; returns the new file name, null if none sent, or false if invalid
function save_upload($field, $dir) {
    $f = $_FILES[$field] ?? null;
    if (!$f || $f['error'] === UPLOAD_ERR_NO_FILE) return null;
    if ($f['error'] !== UPLOAD_ERR_OK || $f['size'] > 5 * 1024 * 1024) return false;
    $types = ['image/jpeg' => 'jpg', 'image/png' => 'png', 'image/webp' => 'webp'];
    $mime = (new finfo(FILEINFO_MIME_TYPE))->file($f['tmp_name']);
    if (!isset($types[$mime]) || !getimagesize($f['tmp_name'])) return false;
    $name = bin2hex(random_bytes(8)) . '.' . $types[$mime];
    return move_uploaded_file($f['tmp_name'], $dir . $name) ? $name : false;
}
function delete_image($name, $dir) {
    if ($name && basename($name) === $name && is_file($dir . $name)) @unlink($dir . $name);
}

$edit = null; $error = '';
if (isset($_GET['edit'])) {
    $st = $pdo->prepare('SELECT * FROM cameras WHERE id = ?');
    $st->execute([(int)$_GET['edit']]);
    $edit = $st->fetch() ?: null;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    check_csrf();
    $action = $_POST['action'] ?? '';
    $id = (int)($_POST['id'] ?? 0);

    if ($action === 'delete') {
        $st = $pdo->prepare('SELECT * FROM cameras WHERE id = ?'); $st->execute([$id]); $cam = $st->fetch();
        $n = $pdo->prepare('SELECT COUNT(*) FROM rentals WHERE camera_id = ?'); $n->execute([$id]);
        if (!$cam) {
            flash('Camera not found.', 'error');
        } elseif ($n->fetchColumn() > 0) {
            // Deleting would also wipe its rental history (ON DELETE CASCADE)
            flash('This camera has rentals, so it can\'t be deleted. Set its stock to 0 to stop new bookings.', 'error');
        } else {
            $pdo->prepare('DELETE FROM cameras WHERE id = ?')->execute([$id]);
            delete_image($cam['image'], $imgDir);
            flash('Camera deleted.');
        }
        header("Location: $back"); exit;
    }

    // Add or update
    $d = [
        'brand' => trim($_POST['brand'] ?? ''), 'model' => trim($_POST['model'] ?? ''),
        'category' => $_POST['category'] ?? '', 'description' => trim($_POST['description'] ?? ''),
        'daily_rate' => $_POST['daily_rate'] ?? '', 'stock' => $_POST['stock'] ?? '',
    ];
    if ($d['brand'] === '' || $d['model'] === '' || !in_array($d['category'], CATEGORIES, true)
        || !is_numeric($d['daily_rate']) || $d['daily_rate'] <= 0
        || filter_var($d['stock'], FILTER_VALIDATE_INT, ['options' => ['min_range' => 0]]) === false) {
        $error = 'Fill in brand, model and category, a price above 0, and a stock of 0 or more.';
    } else {
        $img = save_upload('image', $imgDir);
        if ($img === false) {
            $error = 'Photo must be a JPG, PNG or WEBP under 5 MB.';
        } elseif ($action === 'update' && $id) {
            $st = $pdo->prepare('SELECT image FROM cameras WHERE id = ?'); $st->execute([$id]); $old = $st->fetchColumn();
            $newImg = $img ?? (isset($_POST['remove_image']) ? null : $old);
            $pdo->prepare('UPDATE cameras SET brand=?, model=?, category=?, description=?, daily_rate=?, stock=?, image=? WHERE id=?')
                ->execute([...array_values($d), $newImg, $id]);
            if ($old && $old !== $newImg) delete_image($old, $imgDir);
            flash('Camera updated.');
            header("Location: $back"); exit;
        } else {
            $pdo->prepare('INSERT INTO cameras (brand, model, category, description, daily_rate, stock, image) VALUES (?,?,?,?,?,?,?)')
                ->execute([...array_values($d), $img]);
            flash('Camera added.');
            header("Location: $back"); exit;
        }
    }
    $edit = $action === 'update' ? array_merge(['id' => $id, 'image' => null], $d) : $d; // keep typed values on error
}

$cams = $pdo->query('SELECT c.*, (SELECT COUNT(*) FROM rentals r WHERE r.camera_id = c.id AND r.status IN (\'pending\',\'approved\',\'out\')) active
    FROM cameras c ORDER BY c.brand, c.model')->fetchAll();
$isEdit = !empty($edit['id']);
$pageTitle = 'Admin — Cameras';
require __DIR__ . '/../includes/header.php';
?>
<?php $adminTitle = 'Cameras'; require __DIR__ . '/../includes/admin-nav.php'; ?>

<div class="admin-grid">
  <form method="post" enctype="multipart/form-data" class="form panel" id="camera-form">
    <h2><?= $isEdit ? 'Edit camera' : 'Add a camera' ?></h2>
    <?php if ($error): ?><p class="alert" role="alert"><?= e($error) ?></p><?php endif; ?>
    <input type="hidden" name="csrf" value="<?= csrf_token() ?>">
    <input type="hidden" name="action" value="<?= $isEdit ? 'update' : 'add' ?>">
    <?php if ($isEdit): ?><input type="hidden" name="id" value="<?= (int)$edit['id'] ?>"><?php endif; ?>
    <label>Brand <input name="brand" value="<?= e($edit['brand'] ?? '') ?>" maxlength="60" required></label>
    <label>Model <input name="model" value="<?= e($edit['model'] ?? '') ?>" maxlength="100" required></label>
    <label>Category
      <select name="category" required>
        <?php foreach (CATEGORIES as $c): ?><option <?= ($edit['category'] ?? '') === $c ? 'selected' : '' ?>><?= $c ?></option><?php endforeach; ?>
      </select>
    </label>
    <label>Description <textarea name="description" rows="3"><?= e($edit['description'] ?? '') ?></textarea></label>
    <div class="two">
      <label>Price per day (₱) <input type="number" name="daily_rate" min="1" step="0.01" value="<?= e($edit['daily_rate'] ?? '') ?>" required></label>
      <label>Stock <input type="number" name="stock" min="0" step="1" value="<?= e($edit['stock'] ?? 1) ?>" required></label>
    </div>
    <label>Photo <input type="file" name="image" accept="image/jpeg,image/png,image/webp"></label>
    <?php if (!empty($edit['image'])): ?>
      <div class="current-img"><div class="thumb mini"><?= camera_img($edit) ?></div>
        <label class="check"><input type="checkbox" name="remove_image"> Remove photo</label></div>
    <?php endif; ?>
    <div class="actions">
      <button class="btn"><?= $isEdit ? 'Save changes' : 'Add camera' ?></button>
      <?php if ($isEdit): ?><a class="btn ghost" href="<?= $back ?>">Cancel</a><?php endif; ?>
    </div>
  </form>

  <div>
    <h2><?= count($cams) ?> camera<?= count($cams) === 1 ? '' : 's' ?> in catalog</h2>
    <table class="table stack">
      <thead><tr><th scope="col"><span class="sr">Photo</span></th><th scope="col">Item</th><th scope="col" class="num">Price/day</th><th scope="col" class="num">Stock</th><th scope="col"><span class="sr">Actions</span></th></tr></thead><tbody>
      <?php foreach ($cams as $c): ?>
      <tr>
        <td data-label=""><div class="thumb mini"><?= camera_img($c) ?></div></td>
        <td data-label="Item"><?= e($c['brand'] . ' ' . $c['model']) ?><br><small><?= e($c['category']) ?><?= $c['active'] ? ' · ' . (int)$c['active'] . ' active rental(s)' : '' ?></small></td>
        <td data-label="Price/day" class="num">₱<?= number_format($c['daily_rate'], 2) ?></td>
        <td data-label="Stock" class="num"><?php if ((int)$c['stock'] < 1): ?><span class="status cancelled-s">Out</span><?php elseif ((int)$c['stock'] === 1): ?><span class="status pending">1 left</span><?php else: ?><?= (int)$c['stock'] ?><?php endif; ?></td>
        <td class="actions" data-label="">
          <a class="btn small" href="<?= $back ?>?edit=<?= (int)$c['id'] ?>#camera-form">Edit</a>
          <form method="post" onsubmit="return confirm('Delete <?= e(addslashes($c['brand'] . ' ' . $c['model'])) ?>?')">
            <input type="hidden" name="csrf" value="<?= csrf_token() ?>">
            <input type="hidden" name="action" value="delete">
            <input type="hidden" name="id" value="<?= (int)$c['id'] ?>">
            <button class="btn small danger">Delete</button>
          </form>
        </td>
      </tr>
      <?php endforeach; ?>
    </tbody></table>
  </div>
</div>
<?php require __DIR__ . '/../includes/footer.php'; ?>
