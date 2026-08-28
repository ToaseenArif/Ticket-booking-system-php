<?php
/**
 * admin/trains.php
 * Wayfare Train Schedule & Railway Management
 */

require_once __DIR__ . '/includes/auth.php';
require_admin();

$page_title = 'Train Management';
$page_subtitle = 'Manage railway services, express trains, departure timetables, and class pricing';

$message = '';
$error = '';
$action = $_GET['action'] ?? 'list';
$edit_id = (int) ($_GET['id'] ?? 0);

// ── Handle POST Submissions ──
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $csrf = $_POST['csrf_token'] ?? '';
    if (!verify_admin_csrf($csrf)) {
        $error = 'Security verification failed. Please refresh and try again.';
    } else {
        $post_action = $_POST['form_action'] ?? '';

        // 1. ADD TRAIN
        if ($post_action === 'create_train') {
            $operator  = trim($_POST['operator'] ?? '');
            $from_city = trim($_POST['from_city'] ?? '');
            $to_city   = trim($_POST['to_city'] ?? '');
            $price     = (float) ($_POST['price'] ?? 0);
            $duration  = trim($_POST['duration'] ?? '');
            $departs   = trim($_POST['departs'] ?? '');

            if ($operator === '' || $from_city === '' || $to_city === '' || $price <= 0 || $departs === '') {
                $error = 'Please provide all train service details with a valid economy price.';
            } else {
                $ins = $pdo->prepare('
                    INSERT INTO routes (type, from_city, to_city, operator, price, duration, departs)
                    VALUES ("train", :from, :to, :op, :price, :dur, :dep)
                ');
                $ins->execute([
                    'from'  => $from_city,
                    'to'    => $to_city,
                    'op'    => $operator,
                    'price' => $price,
                    'dur'   => $duration ?: '4 h 10 min',
                    'dep'   => $departs,
                ]);
                $message = 'Train service "' . h($operator) . '" added successfully.';
                $action = 'list';
            }
        }

        // 2. EDIT TRAIN
        if ($post_action === 'update_train') {
            $route_id  = (int) ($_POST['route_id'] ?? 0);
            $operator  = trim($_POST['operator'] ?? '');
            $from_city = trim($_POST['from_city'] ?? '');
            $to_city   = trim($_POST['to_city'] ?? '');
            $price     = (float) ($_POST['price'] ?? 0);
            $duration  = trim($_POST['duration'] ?? '');
            $departs   = trim($_POST['departs'] ?? '');

            if ($route_id <= 0 || $operator === '' || $from_city === '' || $to_city === '' || $price <= 0) {
                $error = 'Please provide all train service details with a valid economy price.';
            } else {
                $up = $pdo->prepare('
                    UPDATE routes 
                    SET from_city = :from, to_city = :to, operator = :op, price = :price, duration = :dur, departs = :dep
                    WHERE id = :id AND type = "train"
                ');
                $up->execute([
                    'from'  => $from_city,
                    'to'    => $to_city,
                    'op'    => $operator,
                    'price' => $price,
                    'dur'   => $duration ?: '4 h 10 min',
                    'dep'   => $departs,
                    'id'    => $route_id,
                ]);
                $message = 'Train service details updated successfully.';
                $action = 'list';
            }
        }

        // 3. DELETE TRAIN
        if ($post_action === 'delete_train') {
            $route_id = (int) ($_POST['route_id'] ?? 0);
            $del = $pdo->prepare('DELETE FROM routes WHERE id = :id AND type = "train"');
            $del->execute(['id' => $route_id]);
            $message = 'Train service schedule deleted successfully.';
            $action = 'list';
        }
    }
}

// ── Search & Filter ──
$search = trim($_GET['search'] ?? '');
$sql = '
    SELECT r.*, COUNT(b.id) AS total_booked
    FROM routes r
    LEFT JOIN bookings b ON r.id = b.route_id
    WHERE r.type = "train"
';
$params = [];

if ($search !== '') {
    $sql .= ' AND (r.operator LIKE :q1 OR r.from_city LIKE :q2 OR r.to_city LIKE :q3)';
    $qTerm = '%' . $search . '%';
    $params['q1'] = $qTerm;
    $params['q2'] = $qTerm;
    $params['q3'] = $qTerm;
}

$sql .= ' GROUP BY r.id ORDER BY r.from_city ASC, r.price ASC';
$stmt = $pdo->prepare($sql);
$stmt->execute($params);
$trains = $stmt->fetchAll();

// If editing, load record
$edit_train = null;
if ($action === 'edit' && $edit_id > 0) {
    $eStmt = $pdo->prepare('SELECT * FROM routes WHERE id = :id AND type = "train"');
    $eStmt->execute(['id' => $edit_id]);
    $edit_train = $eStmt->fetch();
    if (!$edit_train) {
        $error = 'Train schedule not found.';
        $action = 'list';
    }
}

include __DIR__ . '/includes/header.php';
?>

<?php if ($message): ?>
  <div class="admin-alert admin-alert-success">
    <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M22 11.08V12a10 10 0 1 1-5.93-9.14"></path><polyline points="22 4 12 14.01 9 11.01"></polyline></svg>
    <span><?= h($message) ?></span>
  </div>
<?php endif; ?>

<?php if ($error): ?>
  <div class="admin-alert admin-alert-danger">
    <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><circle cx="12" cy="12" r="10"></circle><line x1="12" y1="8" x2="12" y2="12"></line><line x1="12" y1="16" x2="12.01" y2="16"></line></svg>
    <span><?= h($error) ?></span>
  </div>
<?php endif; ?>

<?php if ($action === 'create' || $action === 'edit'): ?>
  <!-- CREATE / EDIT TRAIN FORM -->
  <div class="admin-card">
    <div class="admin-card-header">
      <div>
        <h3><?= $action === 'create' ? 'Add New Train Route &amp; Express' : 'Edit Train Route' ?></h3>
        <p>Configure railway service name, departure station, and baseline economy seat price</p>
      </div>
      <a href="trains.php" class="admin-btn admin-btn-secondary">&larr; Back to Trains List</a>
    </div>

    <div class="admin-card-body">
      <form method="post" action="trains.php">
        <input type="hidden" name="csrf_token" value="<?= admin_csrf_token() ?>">
        <input type="hidden" name="form_action" value="<?= $action === 'create' ? 'create_train' : 'update_train' ?>">
        <?php if ($action === 'edit'): ?>
          <input type="hidden" name="route_id" value="<?= (int) $edit_train['id'] ?>">
        <?php endif; ?>

        <div class="form-grid-3">
          <div class="form-group">
            <label for="operator">Railway Express &amp; Train Service *</label>
            <input type="text" id="operator" name="operator" class="admin-input" value="<?= h($edit_train['operator'] ?? '') ?>" placeholder="e.g. Pakistan Railways - Green Line or Karakoram" required>
          </div>

          <div class="form-group">
            <label for="from_city">Departure Station / City *</label>
            <input type="text" id="from_city" name="from_city" class="admin-input" value="<?= h($edit_train['from_city'] ?? '') ?>" placeholder="e.g. Lahore, Karachi, Islamabad" required>
          </div>

          <div class="form-group">
            <label for="to_city">Arrival Station / City *</label>
            <input type="text" id="to_city" name="to_city" class="admin-input" value="<?= h($edit_train['to_city'] ?? '') ?>" placeholder="e.g. Islamabad, Karachi, Quetta" required>
          </div>

          <div class="form-group">
            <label for="departs">Departure Time *</label>
            <input type="text" id="departs" name="departs" class="admin-input" value="<?= h($edit_train['departs'] ?? '') ?>" placeholder="e.g. 06:15 AM or 03:00 PM" required>
          </div>

          <div class="form-group">
            <label for="duration">Journey Duration</label>
            <input type="text" id="duration" name="duration" class="admin-input" value="<?= h($edit_train['duration'] ?? '') ?>" placeholder="e.g. 4 h 10 min or 18 h">
          </div>

          <div class="form-group">
            <label for="price">Standard Economy Fare (PKR) *</label>
            <input type="number" step="1" min="1" id="price" name="price" class="admin-input" value="<?= (float)($edit_train['price'] ?? 800) ?>" placeholder="800" required>
          </div>
        </div>

        <div style="margin-top: 16px; display:flex; gap:12px;">
          <button type="submit" class="admin-btn admin-btn-primary">
            <?= $action === 'create' ? 'Publish Train Schedule' : 'Save Train Changes' ?>
          </button>
          <a href="trains.php" class="admin-btn admin-btn-secondary">Cancel</a>
        </div>
      </form>
    </div>
  </div>

<?php else: ?>
  <!-- TRAINS LISTING TABLE -->
  <div class="admin-card">
    <div class="admin-card-header">
      <div>
        <h3>Scheduled Railway Services (<?= count($trains) ?>)</h3>
        <p>Active passenger trains and fare tiers across all railway corridors</p>
      </div>

      <div class="admin-search-bar">
        <form method="get" action="trains.php" style="display:flex; gap:10px; flex-wrap:wrap;">
          <input type="text" name="search" class="admin-input" placeholder="Search train or station..." value="<?= h($search) ?>">
          <button type="submit" class="admin-btn admin-btn-secondary">Filter</button>
          <?php if ($search !== ''): ?>
            <a href="trains.php" class="admin-btn admin-btn-secondary">Reset</a>
          <?php endif; ?>
        </form>

        <a href="trains.php?action=create" class="admin-btn admin-btn-primary">
          <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><line x1="12" y1="5" x2="12" y2="19"></line><line x1="5" y1="12" x2="19" y2="12"></line></svg>
          Add Train Route
        </a>
      </div>
    </div>

    <div class="table-responsive">
      <table class="admin-table">
        <thead>
          <tr>
            <th>ID</th>
            <th>Train Service / Express</th>
            <th>Route (Origin &rarr; Dest)</th>
            <th>Departure</th>
            <th>Duration</th>
            <th>Economy Fare</th>
            <th>Sleeper / First Class</th>
            <th>Bookings</th>
            <th style="text-align:right;">Actions</th>
          </tr>
        </thead>
        <tbody>
          <?php if (!empty($trains)): ?>
            <?php foreach ($trains as $tr): ?>
              <tr>
                <td>#<?= (int)$tr['id'] ?></td>
                <td>
                  <strong><?= h($tr['operator']) ?></strong><br>
                  <span class="badge badge-warning" style="font-size:10px; margin-top:2px;">Railway</span>
                </td>
                <td>
                  <strong style="color:#fff;"><?= h($tr['from_city']) ?></strong> &rarr; 
                  <strong style="color:#fff;"><?= h($tr['to_city']) ?></strong>
                </td>
                <td><strong style="color:var(--admin-accent);"><?= h($tr['departs']) ?></strong></td>
                <td><?= h($tr['duration']) ?></td>
                <td><strong style="color:#34d399; font-size:14px;">Rs <?= number_format($tr['price']) ?></strong></td>
                <td>
                  <span style="font-size:11.5px; color:var(--admin-text-muted);">
                    Sleeper: Rs <?= number_format($tr['price'] * 1.95) ?><br>
                    First: Rs <?= number_format($tr['price'] * 2.4) ?>
                  </span>
                </td>
                <td>
                  <span class="badge <?= (int)$tr['total_booked'] > 0 ? 'badge-success' : 'badge-purple' ?>">
                    <?= (int)$tr['total_booked'] ?> Booked
                  </span>
                </td>
                <td style="text-align:right; white-space:nowrap;">
                  <a href="trains.php?action=edit&id=<?= (int)$tr['id'] ?>" class="admin-btn admin-btn-secondary admin-btn-sm">Edit</a>
                  <form method="post" action="trains.php" style="display:inline-block;" onsubmit="return confirm('Are you sure you want to delete this train service?')">
                    <input type="hidden" name="csrf_token" value="<?= admin_csrf_token() ?>">
                    <input type="hidden" name="form_action" value="delete_train">
                    <input type="hidden" name="route_id" value="<?= (int)$tr['id'] ?>">
                    <button type="submit" class="admin-btn admin-btn-danger admin-btn-sm">Delete</button>
                  </form>
                </td>
              </tr>
            <?php endforeach; ?>
          <?php else: ?>
            <tr>
              <td colspan="9" style="text-align:center; padding:36px; color:var(--admin-text-muted);">
                No train services found matching your query.
              </td>
            </tr>
          <?php endif; ?>
        </tbody>
      </table>
    </div>
  </div>
<?php endif; ?>

<?php include __DIR__ . '/includes/footer.php'; ?>
