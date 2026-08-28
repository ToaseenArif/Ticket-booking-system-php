<?php
/**
 * admin/guides.php
 * Manage Certified Tour Guides & Guide Reservation Bookings
 */

require_once __DIR__ . '/includes/auth.php';
require_admin();

$page_title = 'Tour Guides Management';
$page_subtitle = 'Manage certified local tour guides, daily rates, availability, and view hire bookings';

$action = $_GET['action'] ?? 'list';
$tab    = $_GET['tab'] ?? 'guides';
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
            $languages    = trim($_POST['languages'] ?? 'English, Urdu');
            $experience   = (int)($_POST['experience_years'] ?? 3);
            $description  = trim($_POST['description'] ?? '');
            $price        = (float)($_POST['price'] ?? 2500.00);
            $availability = trim($_POST['availability'] ?? 'Available');
            $status       = trim($_POST['status'] ?? 'Available');
            $profile_fallback = trim($_POST['profile_image'] ?? 'folk.jpg');

            // Handle direct profile image upload
            require_once __DIR__ . '/../includes/uploader.php';
            $uploadRes = handle_image_upload('profile_image_file', 'guide_', $profile_fallback);
            if (!$uploadRes['success']) {
                $err = $uploadRes['error'];
            } else {
                $profile_img = $uploadRes['filename'];
            }

            if (!$err && ($name === '' || $city === '')) {
                $err = 'Guide Name and City are required fields.';
            } elseif (!$err) {
                if ($sub_action === 'create') {
                    $stmt = $pdo->prepare('
                        INSERT INTO guides (name, profile_image, city, languages, experience_years, description, price, availability, status)
                        VALUES (:name, :img, :city, :lang, :exp, :desc, :price, :avail, :stat)
                    ');
                    $stmt->execute([
                        'name'  => $name,
                        'img'   => $profile_img ?: 'folk.jpg',
                        'city'  => $city,
                        'lang'  => $languages,
                        'exp'   => $experience,
                        'desc'  => $description,
                        'price' => $price,
                        'avail' => $availability,
                        'stat'  => $status,
                    ]);
                    header('Location: guides.php?msg=' . urlencode('Tour Guide added successfully!'));
                    exit;
                } else {
                    $edit_id = (int)$_POST['edit_id'];
                    $stmt = $pdo->prepare('
                        UPDATE guides 
                        SET name = :name, profile_image = :img, city = :city, languages = :lang,
                            experience_years = :exp, description = :desc, price = :price,
                            availability = :avail, status = :stat
                        WHERE id = :id
                    ');
                    $stmt->execute([
                        'name'  => $name,
                        'img'   => $profile_img ?: 'folk.jpg',
                        'city'  => $city,
                        'lang'  => $languages,
                        'exp'   => $experience,
                        'desc'  => $description,
                        'price' => $price,
                        'avail' => $availability,
                        'stat'  => $status,
                        'id'    => $edit_id,
                    ]);
                    header('Location: guides.php?msg=' . urlencode('Tour Guide updated successfully!'));
                    exit;
                }
            }
        } elseif ($sub_action === 'delete') {
            $del_id = (int)$_POST['delete_id'];
            $stmt = $pdo->prepare('DELETE FROM guides WHERE id = :id');
            $stmt->execute(['id' => $del_id]);
            header('Location: guides.php?msg=' . urlencode('Tour Guide removed successfully!'));
            exit;
        }
    }
}

if (isset($_GET['msg'])) $msg = $_GET['msg'];

// ── FETCH GUIDE FOR EDITING ──
$editGuide = null;
if ($action === 'edit' && $id > 0) {
    $stmt = $pdo->prepare('SELECT * FROM guides WHERE id = :id');
    $stmt->execute(['id' => $id]);
    $editGuide = $stmt->fetch();
    if (!$editGuide) {
        header('Location: guides.php');
        exit;
    }
}

// ── SEARCH & FILTER PARAMETERS ──
$q    = trim($_GET['q'] ?? '');
$city = trim($_GET['city'] ?? '');

$sql = 'SELECT * FROM guides WHERE 1=1';
$params = [];

if ($q !== '') {
    $sql .= ' AND (name LIKE :q1 OR description LIKE :q2 OR languages LIKE :q3)';
    $params['q1'] = '%' . $q . '%';
    $params['q2'] = '%' . $q . '%';
    $params['q3'] = '%' . $q . '%';
}
if ($city !== '') {
    $sql .= ' AND city = :city';
    $params['city'] = $city;
}

$sql .= ' ORDER BY id DESC';
$stmt = $pdo->prepare($sql);
$stmt->execute($params);
$guides = $stmt->fetchAll();

// ── FETCH GUIDE BOOKINGS ──
$gbStmt = $pdo->query('
    SELECT gb.*, g.name AS guide_name, g.city AS guide_city, u.name AS user_name, u.email AS user_email,
           a.name AS attraction_name
    FROM guide_bookings gb
    JOIN guides g ON gb.guide_id = g.id
    JOIN users u ON gb.user_id = u.id
    LEFT JOIN attractions a ON gb.attraction_id = a.id
    ORDER BY gb.created_at DESC
');
$guideBookings = $gbStmt->fetchAll();

$citiesList = ['Islamabad', 'Lahore', 'Karachi', 'Hunza', 'Skardu', 'Murree', 'Swat', 'Multan', 'Peshawar', 'Nathia Gali', 'Quetta'];

require_once __DIR__ . '/includes/header.php';
?>

<div class="admin-topbar">
  <div class="admin-topbar-title">
    <h1><?= h($page_title) ?></h1>
    <p><?= h($page_subtitle) ?></p>
  </div>
  <div class="admin-topbar-actions">
    <?php if ($action === 'create' || $action === 'edit'): ?>
      <a href="guides.php" class="btn btn-secondary">&larr; Back to List</a>
    <?php else: ?>
      <a href="guides.php?action=create" class="btn btn-primary">+ Add New Tour Guide</a>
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
      <h3><?= $action === 'create' ? 'Add New Certified Tour Guide' : 'Edit Guide: ' . h($editGuide['name']) ?></h3>
    </div>
    <div class="admin-card-body">
      <form method="post" action="guides.php" enctype="multipart/form-data">
        <input type="hidden" name="csrf_token" value="<?= get_admin_csrf_token() ?>">
        <input type="hidden" name="sub_action" value="<?= $action ?>">
        <?php if ($action === 'edit'): ?>
          <input type="hidden" name="edit_id" value="<?= (int)$editGuide['id'] ?>">
        <?php endif; ?>

        <div class="form-grid-2">
          <div class="form-group">
            <label>Guide Full Name <span style="color:var(--danger)">*</span></label>
            <input type="text" name="name" class="form-control" required placeholder="e.g. Ahmed Khan" value="<?= h($editGuide['name'] ?? '') ?>">
          </div>
          <div class="form-group">
            <label>Assigned City <span style="color:var(--danger)">*</span></label>
            <select name="city" class="form-control" required>
              <option value="">Select City</option>
              <?php foreach ($citiesList as $c): ?>
                <option value="<?= h($c) ?>" <?= ($editGuide['city'] ?? '') === $c ? 'selected' : '' ?>><?= h($c) ?></option>
              <?php endforeach; ?>
            </select>
          </div>
        </div>

        <div class="form-grid-3">
          <div class="form-group">
            <label>Daily Guide Rate (PKR)</label>
            <input type="number" step="100" min="500" name="price" class="form-control" required placeholder="2500.00" value="<?= h($editGuide['price'] ?? '2500.00') ?>">
          </div>
          <div class="form-group">
            <label>Experience (Years)</label>
            <input type="number" min="0" max="40" name="experience_years" class="form-control" value="<?= (int)($editGuide['experience_years'] ?? 3) ?>">
          </div>
          <div class="form-group">
            <label>Languages Spoken</label>
            <input type="text" name="languages" class="form-control" placeholder="English, Urdu, Punjabi" value="<?= h($editGuide['languages'] ?? 'English, Urdu') ?>">
          </div>
        </div>

        <div class="form-group">
          <label>Bio / Expertise Description</label>
          <textarea name="description" class="form-control" rows="3" placeholder="Specialization in historical tours, hiking leader, multilingual skills..."><?= h($editGuide['description'] ?? '') ?></textarea>
        </div>

        <div class="form-grid-3">
          <div class="form-group">
            <label>Availability</label>
            <select name="availability" class="form-control">
              <option value="Available" <?= ($editGuide['availability'] ?? '') === 'Available' ? 'selected' : '' ?>>Available</option>
              <option value="Unavailable" <?= ($editGuide['availability'] ?? '') === 'Unavailable' ? 'selected' : '' ?>>Unavailable</option>
              <option value="Booked" <?= ($editGuide['availability'] ?? '') === 'Booked' ? 'selected' : '' ?>>Booked</option>
            </select>
          </div>
          <div class="form-group">
            <label>Account Status</label>
            <select name="status" class="form-control">
              <option value="Available" <?= ($editGuide['status'] ?? '') === 'Available' ? 'selected' : '' ?>>Active / Verified</option>
              <option value="Unavailable" <?= ($editGuide['status'] ?? '') === 'Unavailable' ? 'selected' : '' ?>>Unavailable</option>
              <option value="Suspended" <?= ($editGuide['status'] ?? '') === 'Suspended' ? 'selected' : '' ?>>Suspended</option>
            </select>
          </div>
          <div class="form-group">
            <label>Upload Profile Photo (JPG, PNG, WEBP — Max 5MB)</label>
            <input type="file" name="profile_image_file" class="form-control" accept=".jpg,.jpeg,.png,.webp">
            <input type="hidden" name="profile_image" value="<?= h($editGuide['profile_image'] ?? 'folk.jpg') ?>">
            <div style="font-size:12px; color:var(--text-dim); margin-top:6px;">
              Current Image: <code><?= h($editGuide['profile_image'] ?? 'folk.jpg') ?></code>
              <?php if (!empty($editGuide['profile_image'])): ?>
                &bull; <a href="../<?= h($editGuide['profile_image']) ?>" target="_blank" style="color:var(--accent);">Preview Photo</a>
              <?php endif; ?>
            </div>
          </div>
        </div>

        <div style="display:flex; gap:12px; margin-top:24px;">
          <button type="submit" class="btn btn-primary"><?= $action === 'create' ? 'Add Guide' : 'Save Changes' ?></button>
          <a href="guides.php" class="btn btn-secondary">Cancel</a>
        </div>
      </form>
    </div>
  </div>

<?php else: ?>
  <!-- TABS: GUIDES DIRECTORY vs GUIDE BOOKINGS -->
  <div style="display:flex; gap:10px; margin-bottom:20px;">
    <a href="guides.php?tab=guides" class="btn <?= $tab !== 'bookings' ? 'btn-primary' : 'btn-secondary' ?>">
      Tour Guides (<?= count($guides) ?>)
    </a>
    <a href="guides.php?tab=bookings" class="btn <?= $tab === 'bookings' ? 'btn-primary' : 'btn-secondary' ?>">
      Guide Bookings (<?= count($guideBookings) ?>)
    </a>
  </div>

  <?php if ($tab === 'bookings'): ?>
    <!-- GUIDE BOOKINGS LEDGER -->
    <div class="admin-card">
      <div class="admin-card-header">
        <h3>Customer Guide Bookings (<?= count($guideBookings) ?>)</h3>
      </div>
      <div class="table-responsive">
        <table class="admin-table">
          <thead>
            <tr>
              <th>ID</th>
              <th>Customer</th>
              <th>Guide Hired</th>
              <th>Sight / Attraction</th>
              <th>Tour Date</th>
              <th>Duration</th>
              <th>Fee</th>
              <th>Status</th>
            </tr>
          </thead>
          <tbody>
            <?php if (!empty($guideBookings)): ?>
              <?php foreach ($guideBookings as $gb): ?>
                <tr>
                  <td>#<?= (int)$gb['id'] ?></td>
                  <td>
                    <strong><?= h($gb['user_name']) ?></strong>
                    <div style="font-size:11px; color:var(--text-dim);"><?= h($gb['user_email']) ?></div>
                  </td>
                  <td>
                    <strong><?= h($gb['guide_name']) ?></strong>
                    <div style="font-size:11px; color:var(--text-dim);">📍 <?= h($gb['guide_city']) ?></div>
                  </td>
                  <td><?= h($gb['attraction_name'] ?: 'City Tour') ?></td>
                  <td><?= date('M j, Y', strtotime($gb['booking_date'])) ?></td>
                  <td><?= h($gb['duration']) ?></td>
                  <td><strong style="color:var(--accent);">Rs <?= number_format($gb['guide_fee']) ?></strong></td>
                  <td><span class="badge badge-success">✓ <?= ucfirst(h($gb['status'])) ?></span></td>
                </tr>
              <?php endforeach; ?>
            <?php else: ?>
              <tr>
                <td colspan="8" style="text-align:center; padding:30px; color:var(--text-dim);">No guide bookings recorded yet.</td>
              </tr>
            <?php endif; ?>
          </tbody>
        </table>
      </div>
    </div>

  <?php else: ?>
    <!-- GUIDES LIST -->
    <div class="admin-card" style="margin-bottom: 24px;">
      <div class="admin-card-body" style="padding:16px;">
        <form method="get" action="guides.php" style="display:grid; grid-template-columns: 2fr 1.5fr auto auto; gap:12px; align-items:end;">
          <div class="form-group" style="margin:0;">
            <label>Search Guide or Language</label>
            <input type="text" name="q" class="form-control" placeholder="Name, Urdu, Trekking..." value="<?= h($q) ?>">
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
          <button type="submit" class="btn btn-primary" style="height:38px;">Filter</button>
          <?php if ($q !== '' || $city !== ''): ?>
            <a href="guides.php" class="btn btn-secondary" style="height:38px; display:inline-flex; align-items:center;">Reset</a>
          <?php endif; ?>
        </form>
      </div>
    </div>

    <div class="admin-card">
      <div class="admin-card-header">
        <h3>All Registered Tour Guides (<?= count($guides) ?>)</h3>
      </div>
      <div class="table-responsive">
        <table class="admin-table">
          <thead>
            <tr>
              <th>ID</th>
              <th>Guide Name</th>
              <th>City</th>
              <th>Languages</th>
              <th>Experience</th>
              <th>Daily Rate</th>
              <th>Availability</th>
              <th>Actions</th>
            </tr>
          </thead>
          <tbody>
            <?php if (!empty($guides)): ?>
              <?php foreach ($guides as $g): ?>
                <tr>
                  <td>#<?= (int)$g['id'] ?></td>
                  <td>
                    <div style="font-weight:700; color:var(--text-light);"><?= h($g['name']) ?></div>
                    <div style="font-size:11.5px; color:var(--text-dim); max-width:240px; white-space:nowrap; overflow:hidden; text-overflow:ellipsis;">
                      <?= h($g['description']) ?>
                    </div>
                  </td>
                  <td><strong><?= h($g['city']) ?></strong></td>
                  <td><?= h($g['languages']) ?></td>
                  <td><?= (int)$g['experience_years'] ?> Yrs</td>
                  <td><strong style="color:var(--accent);">Rs <?= number_format($g['price']) ?></strong></td>
                  <td>
                    <?php if ($g['availability'] === 'Available'): ?>
                      <span class="badge badge-success">Available</span>
                    <?php else: ?>
                      <span class="badge badge-warning"><?= h($g['availability']) ?></span>
                    <?php endif; ?>
                  </td>
                  <td>
                    <div style="display:flex; gap:6px;">
                      <a href="guides.php?action=edit&id=<?= (int)$g['id'] ?>" class="btn btn-sm btn-outline-primary">Edit</a>
                      <form method="post" action="guides.php" onsubmit="return confirm('Remove tour guide \'<?= addslashes($g['name']) ?>\'?')" style="margin:0;">
                        <input type="hidden" name="csrf_token" value="<?= get_admin_csrf_token() ?>">
                        <input type="hidden" name="sub_action" value="delete">
                        <input type="hidden" name="delete_id" value="<?= (int)$g['id'] ?>">
                        <button type="submit" class="btn btn-sm btn-outline-danger">Delete</button>
                      </form>
                    </div>
                  </td>
                </tr>
              <?php endforeach; ?>
            <?php else: ?>
              <tr>
                <td colspan="8" style="text-align:center; padding:30px; color:var(--text-dim);">No tour guides found.</td>
              </tr>
            <?php endif; ?>
          </tbody>
        </table>
      </div>
    </div>
  <?php endif; ?>
<?php endif; ?>

<?php require_once __DIR__ . '/includes/footer.php'; ?>
