<?php
/**
 * admin/attractions.php
 * Manage Tourist Attractions & Landmarks CRUD
 */

require_once __DIR__ . '/includes/auth.php';
require_admin();

$page_title = 'Tourist Attractions Management';
$page_subtitle = 'Add, edit, or configure cultural sights and scenic landmarks across Pakistan';

$action = $_GET['action'] ?? 'list';
$id     = (int)($_GET['id'] ?? 0);
$msg    = '';
$err    = '';

// ── HANDLE FORM SUBMISSIONS ──
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $csrf = $_POST['csrf_token'] ?? '';
    if (!verify_admin_csrf($csrf)) {
        $err = 'Invalid or expired CSRF token.';
    } else {
        $sub_action = $_POST['sub_action'] ?? '';

        if ($sub_action === 'create' || $sub_action === 'edit') {
            $name         = trim($_POST['name'] ?? '');
            $city         = trim($_POST['city'] ?? '');
            $province     = trim($_POST['province'] ?? 'Punjab');
            $description  = trim($_POST['description'] ?? '');
            $location     = trim($_POST['location'] ?? '');
            $opening_time = trim($_POST['opening_time'] ?? '09:00 AM');
            $closing_time = trim($_POST['closing_time'] ?? '06:00 PM');
            $category     = trim($_POST['category'] ?? 'Historical');
            $entry_price  = (float)($_POST['entry_price'] ?? 0.00);
            $status       = trim($_POST['status'] ?? 'active');
            $image_fallback = trim($_POST['image'] ?? 'images.jpg');

            // Handle direct image file upload (Part 25 & 26)
            require_once __DIR__ . '/../includes/uploader.php';
            $uploadRes = handle_image_upload('image_file', 'attraction_', $image_fallback);
            if (!$uploadRes['success']) {
                $err = $uploadRes['error'];
            } else {
                $image = $uploadRes['filename'];
            }

            if (!$err && ($name === '' || $city === '')) {
                $err = 'Attraction Name and City are required fields.';
            } elseif (!$err) {
                if ($sub_action === 'create') {
                    $stmt = $pdo->prepare('
                        INSERT INTO attractions (name, city, province, description, image, location, opening_time, closing_time, category, entry_price, status)
                        VALUES (:name, :city, :prov, :desc, :img, :loc, :open, :close, :cat, :price, :stat)
                    ');
                    $stmt->execute([
                        'name'  => $name,
                        'city'  => $city,
                        'prov'  => $province,
                        'desc'  => $description,
                        'img'   => $image ?: 'images.jpg',
                        'loc'   => $location,
                        'open'  => $opening_time,
                        'close' => $closing_time,
                        'cat'   => $category,
                        'price' => $entry_price,
                        'stat'  => $status,
                    ]);
                    header('Location: attractions.php?msg=' . urlencode('Attraction created successfully!'));
                    exit;
                } else {
                    $edit_id = (int)$_POST['edit_id'];
                    $stmt = $pdo->prepare('
                        UPDATE attractions 
                        SET name = :name, city = :city, province = :prov, description = :desc, image = :img,
                            location = :loc, opening_time = :open, closing_time = :close, category = :cat,
                            entry_price = :price, status = :stat
                        WHERE id = :id
                    ');
                    $stmt->execute([
                        'name'  => $name,
                        'city'  => $city,
                        'prov'  => $province,
                        'desc'  => $description,
                        'img'   => $image ?: 'images.jpg',
                        'loc'   => $location,
                        'open'  => $opening_time,
                        'close' => $closing_time,
                        'cat'   => $category,
                        'price' => $entry_price,
                        'stat'  => $status,
                        'id'    => $edit_id,
                    ]);
                    header('Location: attractions.php?msg=' . urlencode('Attraction updated successfully!'));
                    exit;
                }
            }
        } elseif ($sub_action === 'delete') {
            $del_id = (int)$_POST['delete_id'];
            $stmt = $pdo->prepare('DELETE FROM attractions WHERE id = :id');
            $stmt->execute(['id' => $del_id]);
            header('Location: attractions.php?msg=' . urlencode('Attraction deleted successfully!'));
            exit;
        }
    }
}

if (isset($_GET['msg'])) $msg = $_GET['msg'];

// ── FETCH ATTRACTION FOR EDITING ──
$editAtt = null;
if ($action === 'edit' && $id > 0) {
    $stmt = $pdo->prepare('SELECT * FROM attractions WHERE id = :id');
    $stmt->execute(['id' => $id]);
    $editAtt = $stmt->fetch();
    if (!$editAtt) {
        header('Location: attractions.php');
        exit;
    }
}

// ── SEARCH & FILTER PARAMETERS ──
$q    = trim($_GET['q'] ?? '');
$city = trim($_GET['city'] ?? '');
$cat  = trim($_GET['cat'] ?? '');

$sql = 'SELECT * FROM attractions WHERE 1=1';
$params = [];

if ($q !== '') {
    $sql .= ' AND (name LIKE :q1 OR description LIKE :q2 OR location LIKE :q3)';
    $qTerm = '%' . $q . '%';
    $params['q1'] = $qTerm;
    $params['q2'] = $qTerm;
    $params['q3'] = $qTerm;
}
if ($city !== '') {
    $sql .= ' AND city = :city';
    $params['city'] = $city;
}
if ($cat !== '') {
    $sql .= ' AND category = :cat';
    $params['cat'] = $cat;
}

$sql .= ' ORDER BY id DESC';
$stmt = $pdo->prepare($sql);
$stmt->execute($params);
$attractions = $stmt->fetchAll();

// Distinct categories & cities
$citiesList = ['Islamabad', 'Lahore', 'Karachi', 'Hunza', 'Skardu', 'Murree', 'Swat', 'Multan', 'Peshawar', 'Nathia Gali', 'Quetta', 'Gwadar'];
$categories = ['Historical', 'Nature', 'Adventure', 'Religious', 'Cultural', 'Entertainment', 'Family'];

require_once __DIR__ . '/includes/header.php';
?>

<div class="admin-topbar">
  <div class="admin-topbar-title">
    <h1><?= h($page_title) ?></h1>
    <p><?= h($page_subtitle) ?></p>
  </div>
  <div class="admin-topbar-actions">
    <?php if ($action === 'create' || $action === 'edit'): ?>
      <a href="attractions.php" class="btn btn-secondary">&larr; Back to List</a>
    <?php else: ?>
      <a href="attractions.php?action=create" class="btn btn-primary">+ Add New Attraction</a>
    <?php endif; ?>
  </div>
</div>

<?php if ($msg): ?>
  <div class="alert alert-success"><?= h($msg) ?></div>
<?php endif; ?>
<?php if ($err): ?>
  <div class="alert alert-danger"><?= h($err) ?></div>
<?php endif; ?>

<?php if ($action === 'create' || $action === 'edit'): ?>
  <!-- CREATE / EDIT FORM -->
  <div class="admin-card" style="max-width: 820px; margin: 0 auto 30px;">
    <div class="admin-card-header">
      <h3><?= $action === 'create' ? 'Add New Tourist Attraction' : 'Edit Attraction: ' . h($editAtt['name']) ?></h3>
    </div>
    <div class="admin-card-body">
      <form method="post" action="attractions.php" enctype="multipart/form-data">
        <input type="hidden" name="csrf_token" value="<?= get_admin_csrf_token() ?>">
        <input type="hidden" name="sub_action" value="<?= $action ?>">
        <?php if ($action === 'edit'): ?>
          <input type="hidden" name="edit_id" value="<?= (int)$editAtt['id'] ?>">
        <?php endif; ?>

        <div class="form-grid-2">
          <div class="form-group">
            <label>Attraction Name <span style="color:var(--danger)">*</span></label>
            <input type="text" name="name" class="form-control" required placeholder="e.g. Faisal Mosque" value="<?= h($editAtt['name'] ?? '') ?>">
          </div>
          <div class="form-group">
            <label>City <span style="color:var(--danger)">*</span></label>
            <select name="city" class="form-control" required>
              <option value="">Select City</option>
              <?php foreach ($citiesList as $c): ?>
                <option value="<?= h($c) ?>" <?= ($editAtt['city'] ?? '') === $c ? 'selected' : '' ?>><?= h($c) ?></option>
              <?php endforeach; ?>
            </select>
          </div>
        </div>

        <div class="form-grid-3">
          <div class="form-group">
            <label>Province / Region</label>
            <input type="text" name="province" class="form-control" placeholder="e.g. Federal Capital" value="<?= h($editAtt['province'] ?? 'Punjab') ?>">
          </div>
          <div class="form-group">
            <label>Category</label>
            <select name="category" class="form-control">
              <?php foreach ($categories as $catItem): ?>
                <option value="<?= h($catItem) ?>" <?= ($editAtt['category'] ?? '') === $catItem ? 'selected' : '' ?>><?= h($catItem) ?></option>
              <?php endforeach; ?>
            </select>
          </div>
          <div class="form-group">
            <label>Entry Price (PKR)</label>
            <input type="number" step="0.01" min="0" name="entry_price" class="form-control" placeholder="0.00" value="<?= h($editAtt['entry_price'] ?? '0.00') ?>">
          </div>
        </div>

        <div class="form-group">
          <label>Address / Exact Location</label>
          <input type="text" name="location" class="form-control" placeholder="e.g. Shah Faisal Avenue, E-8, Islamabad" value="<?= h($editAtt['location'] ?? '') ?>">
        </div>

        <div class="form-group">
          <label>Description</label>
          <textarea name="description" class="form-control" rows="4" placeholder="Overview, history, visiting tips..."><?= h($editAtt['description'] ?? '') ?></textarea>
        </div>

        <div class="form-grid-3">
          <div class="form-group">
            <label>Opening Time</label>
            <input type="text" name="opening_time" class="form-control" placeholder="09:00 AM" value="<?= h($editAtt['opening_time'] ?? '09:00 AM') ?>">
          </div>
          <div class="form-group">
            <label>Closing Time</label>
            <input type="text" name="closing_time" class="form-control" placeholder="06:00 PM" value="<?= h($editAtt['closing_time'] ?? '06:00 PM') ?>">
          </div>
          <div class="form-group">
            <label>Status</label>
            <select name="status" class="form-control">
              <option value="active" <?= ($editAtt['status'] ?? '') === 'active' ? 'selected' : '' ?>>Active (Visible)</option>
              <option value="upcoming" <?= ($editAtt['status'] ?? '') === 'upcoming' ? 'selected' : '' ?>>Upcoming</option>
              <option value="maintenance" <?= ($editAtt['status'] ?? '') === 'maintenance' ? 'selected' : '' ?>>Under Maintenance</option>
              <option value="inactive" <?= ($editAtt['status'] ?? '') === 'inactive' ? 'selected' : '' ?>>Inactive (Hidden)</option>
            </select>
          </div>
        </div>

        <div class="form-group">
          <label>Upload Attraction Photo (JPG, PNG, WEBP — Max 5MB)</label>
          <input type="file" name="image_file" class="form-control" accept=".jpg,.jpeg,.png,.webp">
          <input type="hidden" name="image" value="<?= h($editAtt['image'] ?? 'images.jpg') ?>">
          <div style="font-size:12px; color:var(--text-dim); margin-top:6px;">
            Current Image: <code><?= h($editAtt['image'] ?? 'images.jpg') ?></code>
            <?php if (!empty($editAtt['image'])): ?>
              &bull; <a href="../<?= h($editAtt['image']) ?>" target="_blank" style="color:var(--accent);">Preview Photo</a>
            <?php endif; ?>
          </div>
        </div>

        <div style="display:flex; gap:12px; margin-top:24px;">
          <button type="submit" class="btn btn-primary"><?= $action === 'create' ? 'Create Attraction' : 'Save Changes' ?></button>
          <a href="attractions.php" class="btn btn-secondary">Cancel</a>
        </div>
      </form>
    </div>
  </div>

<?php else: ?>
  <!-- ATTRACTIONS LIST & FILTER BAR -->
  <div class="admin-card" style="margin-bottom: 24px;">
    <div class="admin-card-body" style="padding:16px;">
      <form method="get" action="attractions.php" style="display:grid; grid-template-columns: 2fr 1.5fr 1.5fr auto auto; gap:12px; align-items:end;">
        <div class="form-group" style="margin:0;">
          <label>Search Keyword</label>
          <input type="text" name="q" class="form-control" placeholder="Search by name or landmark..." value="<?= h($q) ?>">
        </div>
        <div class="form-group" style="margin:0;">
          <label>Filter by City</label>
          <select name="city" class="form-control">
            <option value="">All Cities</option>
            <?php foreach ($citiesList as $c): ?>
              <option value="<?= h($c) ?>" <?= $city === $c ? 'selected' : '' ?>><?= h($c) ?></option>
            <?php endforeach; ?>
          </select>
        </div>
        <div class="form-group" style="margin:0;">
          <label>Filter by Category</label>
          <select name="cat" class="form-control">
            <option value="">All Categories</option>
            <?php foreach ($categories as $catItem): ?>
              <option value="<?= h($catItem) ?>" <?= $cat === $catItem ? 'selected' : '' ?>><?= h($catItem) ?></option>
            <?php endforeach; ?>
          </select>
        </div>
        <button type="submit" class="btn btn-primary" style="height:38px;">Filter</button>
        <?php if ($q !== '' || $city !== '' || $cat !== ''): ?>
          <a href="attractions.php" class="btn btn-secondary" style="height:38px; display:inline-flex; align-items:center;">Reset</a>
        <?php endif; ?>
      </form>
    </div>
  </div>

  <div class="admin-card">
    <div class="admin-card-header">
      <h3>All Attractions (<?= count($attractions) ?>)</h3>
    </div>
    <div class="table-responsive">
      <table class="admin-table">
        <thead>
          <tr>
            <th>ID</th>
            <th>Attraction</th>
            <th>City &amp; Province</th>
            <th>Category</th>
            <th>Hours</th>
            <th>Entry Fee</th>
            <th>Status</th>
            <th>Actions</th>
          </tr>
        </thead>
        <tbody>
          <?php if (!empty($attractions)): ?>
            <?php foreach ($attractions as $att): ?>
              <tr>
                <td>#<?= (int)$att['id'] ?></td>
                <td>
                  <div style="font-weight:700; color:var(--text-light);"><?= h($att['name']) ?></div>
                  <div style="font-size:11.5px; color:var(--text-dim); max-width:240px; white-space:nowrap; overflow:hidden; text-overflow:ellipsis;">
                    <?= h($att['location'] ?: $att['description']) ?>
                  </div>
                </td>
                <td>
                  <strong><?= h($att['city']) ?></strong>
                  <div style="font-size:11px; color:var(--text-dim);"><?= h($att['province']) ?></div>
                </td>
                <td><span class="badge badge-info"><?= h($att['category']) ?></span></td>
                <td><?= h($att['opening_time']) ?> &ndash; <?= h($att['closing_time']) ?></td>
                <td>
                  <strong style="color:var(--accent);">
                    <?= (float)$att['entry_price'] > 0 ? 'Rs ' . number_format($att['entry_price']) : 'Free' ?>
                  </strong>
                </td>
                <td>
                  <?php if ($att['status'] === 'active'): ?>
                    <span class="badge badge-success">Active</span>
                  <?php elseif ($att['status'] === 'upcoming'): ?>
                    <span class="badge badge-warning">Upcoming</span>
                  <?php else: ?>
                    <span class="badge badge-secondary"><?= h($att['status']) ?></span>
                  <?php endif; ?>
                </td>
                <td>
                  <div style="display:flex; gap:6px;">
                    <a href="attractions.php?action=edit&id=<?= (int)$att['id'] ?>" class="btn btn-sm btn-outline-primary">Edit</a>
                    <form method="post" action="attractions.php" onsubmit="return confirm('Delete attraction \'<?= addslashes($att['name']) ?>\'?')" style="margin:0;">
                      <input type="hidden" name="csrf_token" value="<?= get_admin_csrf_token() ?>">
                      <input type="hidden" name="sub_action" value="delete">
                      <input type="hidden" name="delete_id" value="<?= (int)$att['id'] ?>">
                      <button type="submit" class="btn btn-sm btn-outline-danger">Delete</button>
                    </form>
                  </div>
                </td>
              </tr>
            <?php endforeach; ?>
          <?php else: ?>
            <tr>
              <td colspan="8" style="text-align:center; padding:30px; color:var(--text-dim);">No tourist attractions found.</td>
            </tr>
          <?php endif; ?>
        </tbody>
      </table>
    </div>
  </div>
<?php endif; ?>

<?php require_once __DIR__ . '/includes/footer.php'; ?>
