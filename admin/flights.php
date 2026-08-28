<?php
/**
 * admin/flights.php
 * Wayfare Flight Route Management
 */

require_once __DIR__ . '/includes/auth.php';
require_admin();

$page_title = 'Flight Management';
$page_subtitle = 'Manage commercial airline flight schedules, routes, and base fares';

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

        // 1. ADD FLIGHT
        if ($post_action === 'create_flight') {
            $operator  = trim($_POST['operator'] ?? '');
            $from_city = trim($_POST['from_city'] ?? '');
            $to_city   = trim($_POST['to_city'] ?? '');
            $price     = (float) ($_POST['price'] ?? 0);
            $duration  = trim($_POST['duration'] ?? '');
            $departs   = trim($_POST['departs'] ?? '');

            if ($operator === '' || $from_city === '' || $to_city === '' || $price <= 0 || $departs === '') {
                $error = 'Please fill in all flight route details with a valid price.';
            } else {
                $ins = $pdo->prepare('
                    INSERT INTO routes (type, from_city, to_city, operator, price, duration, departs)
                    VALUES ("flight", :from, :to, :op, :price, :dur, :dep)
                ');
                $ins->execute([
                    'from'  => $from_city,
                    'to'    => $to_city,
                    'op'    => $operator,
                    'price' => $price,
                    'dur'   => $duration ?: '1 h 30 min',
                    'dep'   => $departs,
                ]);
                $message = 'Flight schedule for ' . h($operator) . ' (' . h($from_city) . ' to ' . h($to_city) . ') added successfully.';
                $action = 'list';
            }
        }

        // 2. EDIT FLIGHT
        if ($post_action === 'update_flight') {
            $route_id  = (int) ($_POST['route_id'] ?? 0);
            $operator  = trim($_POST['operator'] ?? '');
            $from_city = trim($_POST['from_city'] ?? '');
            $to_city   = trim($_POST['to_city'] ?? '');
            $price     = (float) ($_POST['price'] ?? 0);
            $duration  = trim($_POST['duration'] ?? '');
            $departs   = trim($_POST['departs'] ?? '');

            if ($route_id <= 0 || $operator === '' || $from_city === '' || $to_city === '' || $price <= 0) {
                $error = 'Please fill in all flight route details with a valid price.';
            } else {
                $up = $pdo->prepare('
                    UPDATE routes 
                    SET from_city = :from, to_city = :to, operator = :op, price = :price, duration = :dur, departs = :dep
                    WHERE id = :id AND type = "flight"
                ');
                $up->execute([
                    'from'  => $from_city,
                    'to'    => $to_city,
                    'op'    => $operator,
                    'price' => $price,
                    'dur'   => $duration ?: '1 h 30 min',
                    'dep'   => $departs,
                    'id'    => $route_id,
                ]);
                $message = 'Flight route details updated successfully.';
                $action = 'list';
            }
        }

        // 3. DELETE FLIGHT
        if ($post_action === 'delete_flight') {
            $route_id = (int) ($_POST['route_id'] ?? 0);
            $del = $pdo->prepare('DELETE FROM routes WHERE id = :id AND type = "flight"');
            $del->execute(['id' => $route_id]);
            $message = 'Flight route deleted successfully.';
            $action = 'list';
        }
    }
}

// ── Search & Filter ──
$search = trim($_GET['search'] ?? '');
$city_filter = trim($_GET['city'] ?? '');

$sql = '
    SELECT r.*, COUNT(b.id) AS total_booked
    FROM routes r
    LEFT JOIN bookings b ON r.id = b.route_id
    WHERE r.type = "flight"
';
$params = [];

if ($search !== '') {
    $sql .= ' AND (r.operator LIKE :q1 OR r.from_city LIKE :q2 OR r.to_city LIKE :q3)';
    $qTerm = '%' . $search . '%';
    $params['q1'] = $qTerm;
    $params['q2'] = $qTerm;
    $params['q3'] = $qTerm;
}

if ($city_filter !== '') {
    $sql .= ' AND (r.from_city = :c1 OR r.to_city = :c2)';
    $params['c1'] = $city_filter;
    $params['c2'] = $city_filter;
}

$sql .= ' GROUP BY r.id ORDER BY r.price ASC';
$stmt = $pdo->prepare($sql);
$stmt->execute($params);
$flights = $stmt->fetchAll();

// If editing, load record
$edit_flight = null;
if ($action === 'edit' && $edit_id > 0) {
    $eStmt = $pdo->prepare('SELECT * FROM routes WHERE id = :id AND type = "flight"');
    $eStmt->execute(['id' => $edit_id]);
    $edit_flight = $eStmt->fetch();
    if (!$edit_flight) {
        $error = 'Flight schedule not found.';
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
  <!-- CREATE / EDIT FLIGHT FORM -->
  <div class="admin-card">
    <div class="admin-card-header">
      <div>
        <h3><?= $action === 'create' ? 'Add New Commercial Flight Route' : 'Edit Flight Route' ?></h3>
        <p>Configure airline carrier, departure timetable, and economy base fare</p>
      </div>
      <a href="flights.php" class="admin-btn admin-btn-secondary">&larr; Back to Flights List</a>
    </div>

    <div class="admin-card-body">
      <form method="post" action="flights.php">
        <input type="hidden" name="csrf_token" value="<?= admin_csrf_token() ?>">
        <input type="hidden" name="form_action" value="<?= $action === 'create' ? 'create_flight' : 'update_flight' ?>">
        <?php if ($action === 'edit'): ?>
          <input type="hidden" name="route_id" value="<?= (int) $edit_flight['id'] ?>">
        <?php endif; ?>

        <div class="form-grid-3">
          <div class="form-group">
            <label for="operator">Airline &amp; Flight Number *</label>
            <input type="text" id="operator" name="operator" class="admin-input" value="<?= h($edit_flight['operator'] ?? '') ?>" placeholder="e.g. PIA - PK-302 or Airblue - PA-201" required>
          </div>

          <div class="form-group">
            <label for="from_city">Origin City (Departure) *</label>
            <input type="text" id="from_city" name="from_city" class="admin-input" value="<?= h($edit_flight['from_city'] ?? '') ?>" placeholder="e.g. Lahore, Karachi, Islamabad" required>
          </div>

          <div class="form-group">
            <label for="to_city">Destination City (Arrival) *</label>
            <input type="text" id="to_city" name="to_city" class="admin-input" value="<?= h($edit_flight['to_city'] ?? '') ?>" placeholder="e.g. Islamabad, Karachi, Quetta" required>
          </div>

          <div class="form-group">
            <label for="departs">Departure Time *</label>
            <input type="text" id="departs" name="departs" class="admin-input" value="<?= h($edit_flight['departs'] ?? '') ?>" placeholder="e.g. 07:00 AM or 04:30 PM" required>
          </div>

          <div class="form-group">
            <label for="duration">Flight Duration</label>
            <input type="text" id="duration" name="duration" class="admin-input" value="<?= h($edit_flight['duration'] ?? '') ?>" placeholder="e.g. 1 h 5 min or 2 h">
          </div>

          <div class="form-group">
            <label for="price">Economy Base Fare (PKR) *</label>
            <input type="number" step="1" min="1" id="price" name="price" class="admin-input" value="<?= (float)($edit_flight['price'] ?? 9999) ?>" placeholder="9999" required>
          </div>
        </div>

        <div style="margin-top: 16px; display:flex; gap:12px;">
          <button type="submit" class="admin-btn admin-btn-primary">
            <?= $action === 'create' ? 'Publish Flight Route' : 'Save Flight Changes' ?>
          </button>
          <a href="flights.php" class="admin-btn admin-btn-secondary">Cancel</a>
        </div>
      </form>
    </div>
  </div>

<?php else: ?>
  <!-- FLIGHTS LISTING TABLE -->
  <div class="admin-card">
    <div class="admin-card-header">
      <div>
        <h3>Scheduled Flight Routes (<?= count($flights) ?>)</h3>
        <p>Active flight sectors and fares available on customer search</p>
      </div>

      <div class="admin-search-bar">
        <form method="get" action="flights.php" style="display:flex; gap:10px; flex-wrap:wrap;">
          <input type="text" name="search" class="admin-input" placeholder="Search airline or city..." value="<?= h($search) ?>">
          <button type="submit" class="admin-btn admin-btn-secondary">Filter</button>
          <?php if ($search !== ''): ?>
            <a href="flights.php" class="admin-btn admin-btn-secondary">Reset</a>
          <?php endif; ?>
        </form>

        <a href="flights.php?action=create" class="admin-btn admin-btn-primary">
          <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><line x1="12" y1="5" x2="12" y2="19"></line><line x1="5" y1="12" x2="19" y2="12"></line></svg>
          Add Flight
        </a>
      </div>
    </div>

    <div class="table-responsive">
      <table class="admin-table">
        <thead>
          <tr>
            <th>ID</th>
            <th>Airline / Flight No</th>
            <th>Route (Origin &rarr; Dest)</th>
            <th>Departure Time</th>
            <th>Flight Time</th>
            <th>Economy Base Fare</th>
            <th>Bookings</th>
            <th style="text-align:right;">Actions</th>
          </tr>
        </thead>
        <tbody>
          <?php if (!empty($flights)): ?>
            <?php foreach ($flights as $fl): ?>
              <tr>
                <td>#<?= (int)$fl['id'] ?></td>
                <td>
                  <strong><?= h($fl['operator']) ?></strong><br>
                  <span class="badge badge-info" style="font-size:10px; margin-top:2px;">Flight</span>
                </td>
                <td>
                  <strong style="color:#fff;"><?= h($fl['from_city']) ?></strong> &rarr; 
                  <strong style="color:#fff;"><?= h($fl['to_city']) ?></strong>
                </td>
                <td><strong style="color:var(--admin-accent);"><?= h($fl['departs']) ?></strong></td>
                <td><?= h($fl['duration']) ?></td>
                <td>
                  <strong style="color:#34d399; font-size:14px;">Rs <?= number_format($fl['price']) ?></strong><br>
                  <span style="font-size:11px; color:var(--admin-text-dim);">Biz: Rs <?= number_format($fl['price'] * 1.85) ?></span>
                </td>
                <td>
                  <span class="badge <?= (int)$fl['total_booked'] > 0 ? 'badge-success' : 'badge-purple' ?>">
                    <?= (int)$fl['total_booked'] ?> Booked
                  </span>
                </td>
                <td style="text-align:right; white-space:nowrap;">
                  <a href="flights.php?action=edit&id=<?= (int)$fl['id'] ?>" class="admin-btn admin-btn-secondary admin-btn-sm">Edit</a>
                  <form method="post" action="flights.php" style="display:inline-block;" onsubmit="return confirm('Are you sure you want to delete this flight schedule? Existing bookings on this route will also be affected.')">
                    <input type="hidden" name="csrf_token" value="<?= admin_csrf_token() ?>">
                    <input type="hidden" name="form_action" value="delete_flight">
                    <input type="hidden" name="route_id" value="<?= (int)$fl['id'] ?>">
                    <button type="submit" class="admin-btn admin-btn-danger admin-btn-sm">Delete</button>
                  </form>
                </td>
              </tr>
            <?php endforeach; ?>
          <?php else: ?>
            <tr>
              <td colspan="8" style="text-align:center; padding:36px; color:var(--admin-text-muted);">
                No flight schedules found matching your query.
              </td>
            </tr>
          <?php endif; ?>
        </tbody>
      </table>
    </div>
  </div>
<?php endif; ?>

<?php include __DIR__ . '/includes/footer.php'; ?>
