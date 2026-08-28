<?php
/**
 * admin/buses.php
 * Wayfare Bus Route & Fleet Management
 */

require_once __DIR__ . '/includes/auth.php';
require_admin();

$page_title = 'Bus Management';
$page_subtitle = 'Manage intercity bus services, operators, departure times, and ticket prices';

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

        // 1. ADD BUS
        if ($post_action === 'create_bus') {
            $operator  = trim($_POST['operator'] ?? '');
            $from_city = trim($_POST['from_city'] ?? '');
            $to_city   = trim($_POST['to_city'] ?? '');
            $price     = (float) ($_POST['price'] ?? 0);
            $duration  = trim($_POST['duration'] ?? '');
            $departs   = trim($_POST['departs'] ?? '');

            if ($operator === '' || $from_city === '' || $to_city === '' || $price <= 0 || $departs === '') {
                $error = 'Please provide all bus route information with a valid ticket price.';
            } else {
                $ins = $pdo->prepare('
                    INSERT INTO routes (type, from_city, to_city, operator, price, duration, departs)
                    VALUES ("bus", :from, :to, :op, :price, :dur, :dep)
                ');
                $ins->execute([
                    'from'  => $from_city,
                    'to'    => $to_city,
                    'op'    => $operator,
                    'price' => $price,
                    'dur'   => $duration ?: '4 h 30 min',
                    'dep'   => $departs,
                ]);
                $message = 'Bus service for ' . h($operator) . ' (' . h($from_city) . ' to ' . h($to_city) . ') added successfully.';
                $action = 'list';
            }
        }

        // 2. EDIT BUS
        if ($post_action === 'update_bus') {
            $route_id  = (int) ($_POST['route_id'] ?? 0);
            $operator  = trim($_POST['operator'] ?? '');
            $from_city = trim($_POST['from_city'] ?? '');
            $to_city   = trim($_POST['to_city'] ?? '');
            $price     = (float) ($_POST['price'] ?? 0);
            $duration  = trim($_POST['duration'] ?? '');
            $departs   = trim($_POST['departs'] ?? '');

            if ($route_id <= 0 || $operator === '' || $from_city === '' || $to_city === '' || $price <= 0) {
                $error = 'Please provide all bus route information with a valid ticket price.';
            } else {
                $up = $pdo->prepare('
                    UPDATE routes 
                    SET from_city = :from, to_city = :to, operator = :op, price = :price, duration = :dur, departs = :dep
                    WHERE id = :id AND type = "bus"
                ');
                $up->execute([
                    'from'  => $from_city,
                    'to'    => $to_city,
                    'op'    => $operator,
                    'price' => $price,
                    'dur'   => $duration ?: '4 h 30 min',
                    'dep'   => $departs,
                    'id'    => $route_id,
                ]);
                $message = 'Bus route updated successfully.';
                $action = 'list';
            }
        }

        // 3. DELETE BUS
        if ($post_action === 'delete_bus') {
            $route_id = (int) ($_POST['route_id'] ?? 0);
            $del = $pdo->prepare('DELETE FROM routes WHERE id = :id AND type = "bus"');
            $del->execute(['id' => $route_id]);
            $message = 'Bus route deleted successfully.';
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
    WHERE r.type = "bus"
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
$buses = $stmt->fetchAll();

// If editing, load record
$edit_bus = null;
if ($action === 'edit' && $edit_id > 0) {
    $eStmt = $pdo->prepare('SELECT * FROM routes WHERE id = :id AND type = "bus"');
    $eStmt->execute(['id' => $edit_id]);
    $edit_bus = $eStmt->fetch();
    if (!$edit_bus) {
        $error = 'Bus schedule not found.';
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
  <!-- CREATE / EDIT BUS FORM -->
  <div class="admin-card">
    <div class="admin-card-header">
      <div>
        <h3><?= $action === 'create' ? 'Add New Intercity Bus Route' : 'Edit Bus Route' ?></h3>
        <p>Configure bus company, departure station, and seat fare</p>
      </div>
      <a href="buses.php" class="admin-btn admin-btn-secondary">&larr; Back to Buses List</a>
    </div>

    <div class="admin-card-body">
      <form method="post" action="buses.php">
        <input type="hidden" name="csrf_token" value="<?= admin_csrf_token() ?>">
        <input type="hidden" name="form_action" value="<?= $action === 'create' ? 'create_bus' : 'update_bus' ?>">
        <?php if ($action === 'edit'): ?>
          <input type="hidden" name="route_id" value="<?= (int) $edit_bus['id'] ?>">
        <?php endif; ?>

        <div class="form-grid-3">
          <div class="form-group">
            <label for="operator">Bus Operator / Fleet *</label>
            <input type="text" id="operator" name="operator" class="admin-input" value="<?= h($edit_bus['operator'] ?? '') ?>" placeholder="e.g. Daewoo Express, Faisal Movers, Bilal Travels" required>
          </div>

          <div class="form-group">
            <label for="from_city">Departure City *</label>
            <input type="text" id="from_city" name="from_city" class="admin-input" value="<?= h($edit_bus['from_city'] ?? '') ?>" placeholder="e.g. Lahore, Islamabad, Multan" required>
          </div>

          <div class="form-group">
            <label for="to_city">Arrival City *</label>
            <input type="text" id="to_city" name="to_city" class="admin-input" value="<?= h($edit_bus['to_city'] ?? '') ?>" placeholder="e.g. Islamabad, Karachi, Peshawar" required>
          </div>

          <div class="form-group">
            <label for="departs">Departure Time *</label>
            <input type="text" id="departs" name="departs" class="admin-input" value="<?= h($edit_bus['departs'] ?? '') ?>" placeholder="e.g. 06:00 AM, 05:00 PM" required>
          </div>

          <div class="form-group">
            <label for="duration">Travel Duration</label>
            <input type="text" id="duration" name="duration" class="admin-input" value="<?= h($edit_bus['duration'] ?? '') ?>" placeholder="e.g. 4 h 30 min or 5 h">
          </div>

          <div class="form-group">
            <label for="price">Standard Seat Fare (PKR) *</label>
            <input type="number" step="1" min="1" id="price" name="price" class="admin-input" value="<?= (float)($edit_bus['price'] ?? 1500) ?>" placeholder="1500" required>
          </div>
        </div>

        <div style="margin-top: 16px; display:flex; gap:12px;">
          <button type="submit" class="admin-btn admin-btn-primary">
            <?= $action === 'create' ? 'Publish Bus Service' : 'Save Bus Changes' ?>
          </button>
          <a href="buses.php" class="admin-btn admin-btn-secondary">Cancel</a>
        </div>
      </form>
    </div>
  </div>

<?php else: ?>
  <!-- BUSES LISTING TABLE -->
  <div class="admin-card">
    <div class="admin-card-header">
      <div>
        <h3>Scheduled Bus Services (<?= count($buses) ?>)</h3>
        <p>Active bus routes across all connected operators</p>
      </div>

      <div class="admin-search-bar">
        <form method="get" action="buses.php" style="display:flex; gap:10px; flex-wrap:wrap;">
          <input type="text" name="search" class="admin-input" placeholder="Search company or city..." value="<?= h($search) ?>">
          <button type="submit" class="admin-btn admin-btn-secondary">Filter</button>
          <?php if ($search !== ''): ?>
            <a href="buses.php" class="admin-btn admin-btn-secondary">Reset</a>
          <?php endif; ?>
        </form>

        <a href="buses.php?action=create" class="admin-btn admin-btn-primary">
          <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><line x1="12" y1="5" x2="12" y2="19"></line><line x1="5" y1="12" x2="19" y2="12"></line></svg>
          Add Bus Route
        </a>
      </div>
    </div>

    <div class="table-responsive">
      <table class="admin-table">
        <thead>
          <tr>
            <th>ID</th>
            <th>Operator / Company</th>
            <th>Route (Origin &rarr; Dest)</th>
            <th>Departure Time</th>
            <th>Duration</th>
            <th>Seat Fare</th>
            <th>Total Bookings</th>
            <th style="text-align:right;">Actions</th>
          </tr>
        </thead>
        <tbody>
          <?php if (!empty($buses)): ?>
            <?php foreach ($buses as $bus): ?>
              <tr>
                <td>#<?= (int)$bus['id'] ?></td>
                <td>
                  <strong><?= h($bus['operator']) ?></strong><br>
                  <span class="badge badge-purple" style="font-size:10px; margin-top:2px;">Bus Service</span>
                </td>
                <td>
                  <strong style="color:#fff;"><?= h($bus['from_city']) ?></strong> &rarr; 
                  <strong style="color:#fff;"><?= h($bus['to_city']) ?></strong>
                </td>
                <td><strong style="color:var(--admin-accent);"><?= h($bus['departs']) ?></strong></td>
                <td><?= h($bus['duration']) ?></td>
                <td><strong style="color:#34d399; font-size:14px;">Rs <?= number_format($bus['price']) ?></strong></td>
                <td>
                  <span class="badge <?= (int)$bus['total_booked'] > 0 ? 'badge-success' : 'badge-purple' ?>">
                    <?= (int)$bus['total_booked'] ?> Booked
                  </span>
                </td>
                <td style="text-align:right; white-space:nowrap;">
                  <a href="buses.php?action=edit&id=<?= (int)$bus['id'] ?>" class="admin-btn admin-btn-secondary admin-btn-sm">Edit</a>
                  <form method="post" action="buses.php" style="display:inline-block;" onsubmit="return confirm('Are you sure you want to delete this bus route?')">
                    <input type="hidden" name="csrf_token" value="<?= admin_csrf_token() ?>">
                    <input type="hidden" name="form_action" value="delete_bus">
                    <input type="hidden" name="route_id" value="<?= (int)$bus['id'] ?>">
                    <button type="submit" class="admin-btn admin-btn-danger admin-btn-sm">Delete</button>
                  </form>
                </td>
              </tr>
            <?php endforeach; ?>
          <?php else: ?>
            <tr>
              <td colspan="8" style="text-align:center; padding:36px; color:var(--admin-text-muted);">
                No bus services found matching your query.
              </td>
            </tr>
          <?php endif; ?>
        </tbody>
      </table>
    </div>
  </div>
<?php endif; ?>

<?php include __DIR__ . '/includes/footer.php'; ?>
