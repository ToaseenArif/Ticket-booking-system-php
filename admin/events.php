<?php
/**
 * admin/events.php
 * Wayfare Event & Ticket Inventory Management
 */

require_once __DIR__ . '/includes/auth.php';
require_admin();

$page_title = 'Event Management';
$page_subtitle = 'Manage live concerts, sports finals, festivals, and multi-tier ticket inventories';

$message = '';
$error = '';
$action = $_GET['action'] ?? 'list';
$edit_id = (int) ($_GET['id'] ?? 0);
$manage_tickets_eid = (int) ($_GET['manage_tickets'] ?? 0);

// ── Handle POST Actions ──
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $csrf = $_POST['csrf_token'] ?? '';
    if (!verify_admin_csrf($csrf)) {
        $error = 'Security check failed. Please refresh and try again.';
    } else {
        $post_action = $_POST['form_action'] ?? '';

        // ── 1. CREATE EVENT ──
        if ($post_action === 'create_event') {
            $title       = trim($_POST['title'] ?? '');
            $description = trim($_POST['description'] ?? '');
            $venue       = trim($_POST['venue'] ?? '');
            $city        = trim($_POST['city'] ?? '');
            $event_date  = trim($_POST['event_date'] ?? '');
            $event_time  = trim($_POST['event_time'] ?? '');
            $category    = trim($_POST['category'] ?? 'Concerts');
            $status      = trim($_POST['status'] ?? 'active');
            $image_fallback = trim($_POST['image'] ?? 'images.jpg');

            // Handle direct image file upload (Part 25 & 26)
            require_once __DIR__ . '/../includes/uploader.php';
            $uploadRes = handle_image_upload('image_file', 'event_', $image_fallback);
            if (!$uploadRes['success']) {
                $error = $uploadRes['error'];
            } else {
                $image = $uploadRes['filename'];
            }

            // Default ticket tier
            $tier_name   = trim($_POST['tier_name'] ?? 'General Admission');
            $tier_price  = (float) ($_POST['tier_price'] ?? 1500);
            $tier_qty    = (int) ($_POST['tier_qty'] ?? 100);

            if (!$error && ($title === '' || $venue === '' || $city === '' || $event_date === '' || $event_time === '')) {
                $error = 'Please fill in all required event details.';
            } elseif (!$error) {
                $ins = $pdo->prepare('
                    INSERT INTO events (title, description, venue, city, event_date, event_time, image, category, status)
                    VALUES (:title, :desc, :venue, :city, :date, :time, :img, :cat, :status)
                ');
                $ins->execute([
                    'title'  => $title,
                    'desc'   => $description,
                    'venue'  => $venue,
                    'city'   => $city,
                    'date'   => $event_date,
                    'time'   => $event_time,
                    'img'    => $image ?: 'images.jpg',
                    'cat'    => $category,
                    'status' => $status,
                ]);
                $new_event_id = $pdo->lastInsertId();

                // Add default ticket tier
                $tIns = $pdo->prepare('
                    INSERT INTO event_tickets (event_id, ticket_type, price, total_quantity, available_quantity)
                    VALUES (:eid, :type, :price, :tot, :avail)
                ');
                $tIns->execute([
                    'eid'   => $new_event_id,
                    'type'  => $tier_name,
                    'price' => $tier_price,
                    'tot'   => $tier_qty,
                    'avail' => $tier_qty,
                ]);

                $message = 'Event "' . h($title) . '" published successfully with standard ticket tier.';
                $action = 'list';
            }
        }

        // ── 2. UPDATE EVENT ──
        if ($post_action === 'update_event') {
            $event_id    = (int) ($_POST['event_id'] ?? 0);
            $title       = trim($_POST['title'] ?? '');
            $description = trim($_POST['description'] ?? '');
            $venue       = trim($_POST['venue'] ?? '');
            $city        = trim($_POST['city'] ?? '');
            $event_date  = trim($_POST['event_date'] ?? '');
            $event_time  = trim($_POST['event_time'] ?? '');
            $category    = trim($_POST['category'] ?? 'Concerts');
            $status      = trim($_POST['status'] ?? 'active');
            $image_fallback = trim($_POST['image'] ?? 'images.jpg');

            // Handle direct image file upload (Part 25 & 26)
            require_once __DIR__ . '/../includes/uploader.php';
            $uploadRes = handle_image_upload('image_file', 'event_', $image_fallback);
            if (!$uploadRes['success']) {
                $error = $uploadRes['error'];
            } else {
                $image = $uploadRes['filename'];
            }

            if (!$error && ($event_id <= 0 || $title === '' || $venue === '' || $city === '' || $event_date === '')) {
                $error = 'Please fill in all required event details.';
            } elseif (!$error) {
                $up = $pdo->prepare('
                    UPDATE events 
                    SET title = :title, description = :desc, venue = :venue, city = :city,
                        event_date = :date, event_time = :time, image = :img, category = :cat, status = :status
                    WHERE id = :id
                ');
                $up->execute([
                    'title'  => $title,
                    'desc'   => $description,
                    'venue'  => $venue,
                    'city'   => $city,
                    'date'   => $event_date,
                    'time'   => $event_time,
                    'img'    => $image ?: 'images.jpg',
                    'cat'    => $category,
                    'status' => $status,
                    'id'     => $event_id,
                ]);
                $message = 'Event details updated successfully.';
                $action = 'list';
            }
        }

        // ── 3. DELETE EVENT ──
        if ($post_action === 'delete_event') {
            $event_id = (int) ($_POST['event_id'] ?? 0);
            $del = $pdo->prepare('DELETE FROM events WHERE id = :id');
            $del->execute(['id' => $event_id]);
            $message = 'Event and associated ticket tiers deleted successfully.';
            $action = 'list';
        }

        // ── 4. ADD TICKET TIER ──
        if ($post_action === 'add_ticket_tier') {
            $event_id = (int) ($_POST['event_id'] ?? 0);
            $tier_name = trim($_POST['ticket_type'] ?? '');
            $price     = (float) ($_POST['price'] ?? 0);
            $quantity  = (int) ($_POST['quantity'] ?? 50);

            if ($event_id <= 0 || $tier_name === '' || $price <= 0 || $quantity <= 0) {
                $error = 'Please provide a tier name, valid price, and quantity.';
            } else {
                $ins = $pdo->prepare('
                    INSERT INTO event_tickets (event_id, ticket_type, price, total_quantity, available_quantity)
                    VALUES (:eid, :name, :price, :tot, :avail)
                ');
                $ins->execute([
                    'eid'   => $event_id,
                    'name'  => $tier_name,
                    'price' => $price,
                    'tot'   => $quantity,
                    'avail' => $quantity,
                ]);
                $message = 'New ticket tier "' . h($tier_name) . '" added.';
            }
        }

        // ── 5. UPDATE TICKET TIER INVENTORY ──
        if ($post_action === 'update_ticket_tier') {
            $ticket_id = (int) ($_POST['ticket_id'] ?? 0);
            $tier_name = trim($_POST['ticket_type'] ?? '');
            $price     = (float) ($_POST['price'] ?? 0);
            $total_qty = (int) ($_POST['total_quantity'] ?? 0);
            $avail_qty = (int) ($_POST['available_quantity'] ?? 0);

            if ($ticket_id <= 0 || $tier_name === '' || $price <= 0) {
                $error = 'Please provide valid tier pricing details.';
            } else {
                $up = $pdo->prepare('
                    UPDATE event_tickets
                    SET ticket_type = :name, price = :price, total_quantity = :tot, available_quantity = :avail
                    WHERE id = :id
                ');
                $up->execute([
                    'name'  => $tier_name,
                    'price' => $price,
                    'tot'   => $total_qty,
                    'avail' => $avail_qty,
                    'id'    => $ticket_id,
                ]);
                $message = 'Ticket tier updated successfully.';
            }
        }

        // ── 6. DELETE TICKET TIER ──
        if ($post_action === 'delete_ticket_tier') {
            $ticket_id = (int) ($_POST['ticket_id'] ?? 0);
            $del = $pdo->prepare('DELETE FROM event_tickets WHERE id = :id');
            $del->execute(['id' => $ticket_id]);
            $message = 'Ticket tier removed.';
        }
    }
}

// ── Search & Filter ──
$search = trim($_GET['search'] ?? '');
$cat_filter = trim($_GET['category'] ?? '');

$sql = '
    SELECT e.*, 
           COUNT(DISTINCT et.id) AS tiers_count,
           COALESCE(SUM(et.available_quantity), 0) AS total_available_seats,
           COUNT(DISTINCT eb.id) AS total_orders
    FROM events e
    LEFT JOIN event_tickets et ON e.id = et.event_id
    LEFT JOIN event_bookings eb ON e.id = eb.event_id
    WHERE 1=1
';
$params = [];

if ($search !== '') {
    $sql .= ' AND (e.title LIKE :q1 OR e.venue LIKE :q2 OR e.city LIKE :q3)';
    $qTerm = '%' . $search . '%';
    $params['q1'] = $qTerm;
    $params['q2'] = $qTerm;
    $params['q3'] = $qTerm;
}

if ($cat_filter !== '') {
    $sql .= ' AND e.category = :cat';
    $params['cat'] = $cat_filter;
}

$sql .= ' GROUP BY e.id ORDER BY e.event_date ASC';
$stmt = $pdo->prepare($sql);
$stmt->execute($params);
$events = $stmt->fetchAll();

// If editing, load record
$edit_event = null;
if ($action === 'edit' && $edit_id > 0) {
    $eStmt = $pdo->prepare('SELECT * FROM events WHERE id = :id');
    $eStmt->execute(['id' => $edit_id]);
    $edit_event = $eStmt->fetch();
    if (!$edit_event) {
        $error = 'Event not found.';
        $action = 'list';
    }
}

// If managing ticket tiers
$manage_event = null;
$event_tiers = [];
if ($manage_tickets_eid > 0) {
    $mStmt = $pdo->prepare('SELECT * FROM events WHERE id = :id');
    $mStmt->execute(['id' => $manage_tickets_eid]);
    $manage_event = $mStmt->fetch();

    if ($manage_event) {
        $tStmt = $pdo->prepare('SELECT * FROM event_tickets WHERE event_id = :eid ORDER BY price ASC');
        $tStmt->execute(['eid' => $manage_tickets_eid]);
        $event_tiers = $tStmt->fetchAll();
    }
}

$categories = ['Concerts', 'Sports', 'Festivals', 'Theatre', 'Conference', 'Exhibition'];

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
  <!-- CREATE / EDIT EVENT FORM -->
  <div class="admin-card">
    <div class="admin-card-header">
      <div>
        <h3><?= $action === 'create' ? 'Create New Live Event' : 'Edit Event Details' ?></h3>
        <p>Configure event title, venue location, schedule, and category</p>
      </div>
      <a href="events.php" class="admin-btn admin-btn-secondary">&larr; Back to Events List</a>
    </div>

    <div class="admin-card-body">
      <form method="post" action="events.php" enctype="multipart/form-data">
        <input type="hidden" name="csrf_token" value="<?= admin_csrf_token() ?>">
        <input type="hidden" name="form_action" value="<?= $action === 'create' ? 'create_event' : 'update_event' ?>">
        <?php if ($action === 'edit'): ?>
          <input type="hidden" name="event_id" value="<?= (int) $edit_event['id'] ?>">
        <?php endif; ?>

        <div class="form-grid-2">
          <div class="form-group" style="grid-column: 1 / -1;">
            <label for="title">Event Title *</label>
            <input type="text" id="title" name="title" class="admin-input" value="<?= h($edit_event['title'] ?? '') ?>" placeholder="e.g. Atif Aslam Grand Live Concert" required>
          </div>

          <div class="form-group" style="grid-column: 1 / -1;">
            <label for="description">Event Description *</label>
            <textarea id="description" name="description" class="admin-textarea" rows="3" placeholder="Provide full details about the performers, lineup, or match..."><?= h($edit_event['description'] ?? '') ?></textarea>
          </div>

          <div class="form-group">
            <label for="venue">Venue Location *</label>
            <input type="text" id="venue" name="venue" class="admin-input" value="<?= h($edit_event['venue'] ?? '') ?>" placeholder="e.g. Gaddafi Stadium or Alhamra Arts Council" required>
          </div>

          <div class="form-group">
            <label for="city">City *</label>
            <input type="text" id="city" name="city" class="admin-input" value="<?= h($edit_event['city'] ?? '') ?>" placeholder="e.g. Lahore, Karachi, Islamabad" required>
          </div>

          <div class="form-group">
            <label for="event_date">Event Date *</label>
            <input type="date" id="event_date" name="event_date" class="admin-input" value="<?= h($edit_event['event_date'] ?? date('Y-m-d', strtotime('+7 days'))) ?>" required>
          </div>

          <div class="form-group">
            <label for="event_time">Door / Show Time *</label>
            <input type="text" id="event_time" name="event_time" class="admin-input" value="<?= h($edit_event['event_time'] ?? '08:00 PM') ?>" placeholder="e.g. 08:00 PM" required>
          </div>

          <div class="form-group">
            <label for="category">Category *</label>
            <select id="category" name="category" class="admin-select" required>
              <?php foreach ($categories as $cat): ?>
                <option value="<?= h($cat) ?>" <?= ($edit_event['category'] ?? 'Concerts') === $cat ? 'selected' : '' ?>><?= h($cat) ?></option>
              <?php endforeach; ?>
            </select>
          </div>

          <div class="form-group">
            <label for="status">Event Status *</label>
            <select id="status" name="status" class="admin-select" required>
              <option value="active" <?= ($edit_event['status'] ?? 'active') === 'active' ? 'selected' : '' ?>>Active / On Sale</option>
              <option value="upcoming" <?= ($edit_event['status'] ?? '') === 'upcoming' ? 'selected' : '' ?>>Upcoming Soon</option>
              <option value="sold_out" <?= ($edit_event['status'] ?? '') === 'sold_out' ? 'selected' : '' ?>>Sold Out</option>
              <option value="cancelled" <?= ($edit_event['status'] ?? '') === 'cancelled' ? 'selected' : '' ?>>Cancelled</option>
            </select>
          </div>

          <div class="form-group" style="grid-column: 1 / -1;">
            <label for="image_file">Upload Event Poster / Image (JPG, PNG, WEBP — Max 5MB)</label>
            <input type="file" id="image_file" name="image_file" class="admin-input" accept=".jpg,.jpeg,.png,.webp">
            <input type="hidden" name="image" value="<?= h($edit_event['image'] ?? 'images.jpg') ?>">
            <div style="font-size:12px; color:var(--admin-text-muted); margin-top:6px;">
              Current Image: <code><?= h($edit_event['image'] ?? 'images.jpg') ?></code>
              <?php if (!empty($edit_event['image'])): ?>
                &bull; <a href="../<?= h($edit_event['image']) ?>" target="_blank" style="color:var(--admin-accent);">Preview Current Image</a>
              <?php endif; ?>
            </div>
          </div>
        </div>

        <?php if ($action === 'create'): ?>
          <h4 style="color:var(--admin-accent); font-size:14px; margin: 20px 0 10px;">Initial Ticket Tier (General Admission)</h4>
          <div class="form-grid-3">
            <div class="form-group">
              <label for="tier_name">Tier Name</label>
              <input type="text" id="tier_name" name="tier_name" class="admin-input" value="General Admission" required>
            </div>
            <div class="form-group">
              <label for="tier_price">Price (PKR)</label>
              <input type="number" step="1" id="tier_price" name="tier_price" class="admin-input" value="2500" required>
            </div>
            <div class="form-group">
              <label for="tier_qty">Available Capacity</label>
              <input type="number" step="1" id="tier_qty" name="tier_qty" class="admin-input" value="500" required>
            </div>
          </div>
        <?php endif; ?>

        <div style="margin-top: 20px; display:flex; gap:12px;">
          <button type="submit" class="admin-btn admin-btn-primary">
            <?= $action === 'create' ? 'Publish Event' : 'Save Event Details' ?>
          </button>
          <a href="events.php" class="admin-btn admin-btn-secondary">Cancel</a>
        </div>
      </form>
    </div>
  </div>

<?php elseif ($manage_event): ?>
  <!-- MANAGE EVENT TICKET TIERS -->
  <div class="admin-card">
    <div class="admin-card-header">
      <div>
        <h3>Ticket Tiers for "<?= h($manage_event['title']) ?>"</h3>
        <p>Location: <?= h($manage_event['venue']) ?>, <?= h($manage_event['city']) ?> &bull; Date: <?= date('M j, Y', strtotime($manage_event['event_date'])) ?></p>
      </div>
      <a href="events.php" class="admin-btn admin-btn-secondary">&larr; Back to Events</a>
    </div>

    <div class="admin-card-body">
      <!-- Add Ticket Tier Form -->
      <form method="post" action="events.php?manage_tickets=<?= (int)$manage_event['id'] ?>" style="background:rgba(11,17,32,0.5); padding:18px; border-radius:10px; margin-bottom:24px; border:1px solid var(--admin-border);">
        <input type="hidden" name="csrf_token" value="<?= admin_csrf_token() ?>">
        <input type="hidden" name="form_action" value="add_ticket_tier">
        <input type="hidden" name="event_id" value="<?= (int)$manage_event['id'] ?>">

        <h4 style="font-size:13.5px; color:#fff; margin-bottom:12px;">Add New Ticket Tier (e.g. VIP, VVIP Front Row)</h4>
        <div class="form-grid-3">
          <div class="form-group" style="margin-bottom:0;">
            <label for="ticket_type">Tier Name *</label>
            <input type="text" id="ticket_type" name="ticket_type" class="admin-input" placeholder="e.g. VIP Golden Circle" required>
          </div>
          <div class="form-group" style="margin-bottom:0;">
            <label for="price">Price (PKR) *</label>
            <input type="number" step="1" min="1" id="price" name="price" class="admin-input" placeholder="6000" required>
          </div>
          <div class="form-group" style="margin-bottom:0;">
            <label for="quantity">Total Passes *</label>
            <input type="number" step="1" min="1" id="quantity" name="quantity" class="admin-input" placeholder="150" required>
          </div>
        </div>
        <div style="margin-top:14px;">
          <button type="submit" class="admin-btn admin-btn-primary admin-btn-sm">+ Add Tier</button>
        </div>
      </form>

      <!-- Existing Tiers List -->
      <h4 style="margin-bottom:14px; color:var(--admin-accent); font-size:15px;">Active Ticket Tiers (<?= count($event_tiers) ?>)</h4>
      <div class="table-responsive">
        <table class="admin-table">
          <thead>
            <tr>
              <th>Tier ID</th>
              <th>Tier Name</th>
              <th>Price (PKR)</th>
              <th>Available / Total</th>
              <th>Status</th>
              <th style="text-align:right;">Actions</th>
            </tr>
          </thead>
          <tbody>
            <?php if (!empty($event_tiers)): ?>
              <?php foreach ($event_tiers as $tier): 
                $isSoldOut = (int)$tier['available_quantity'] <= 0;
              ?>
                <tr>
                  <td>#<?= (int)$tier['id'] ?></td>
                  <td><strong><?= h($tier['ticket_type']) ?></strong></td>
                  <td><strong style="color:#34d399;">Rs <?= number_format($tier['price']) ?></strong></td>
                  <td>
                    <?= (int)$tier['available_quantity'] ?> / <?= (int)$tier['total_quantity'] ?> Passes
                  </td>
                  <td>
                    <span class="badge <?= $isSoldOut ? 'badge-danger' : 'badge-success' ?>">
                      <?= $isSoldOut ? 'Sold Out' : 'Available' ?>
                    </span>
                  </td>
                  <td style="text-align:right; white-space:nowrap;">
                    <form method="post" action="events.php?manage_tickets=<?= (int)$manage_event['id'] ?>" style="display:inline-block;" onsubmit="return confirm('Delete this ticket tier?')">
                      <input type="hidden" name="csrf_token" value="<?= admin_csrf_token() ?>">
                      <input type="hidden" name="form_action" value="delete_ticket_tier">
                      <input type="hidden" name="ticket_id" value="<?= (int)$tier['id'] ?>">
                      <button type="submit" class="admin-btn admin-btn-danger admin-btn-sm">Delete</button>
                    </form>
                  </td>
                </tr>
              <?php endforeach; ?>
            <?php else: ?>
              <tr>
                <td colspan="6" style="text-align:center; padding:24px; color:var(--admin-text-muted);">
                  No ticket tiers defined yet. Please add a ticket tier above.
                </td>
              </tr>
            <?php endif; ?>
          </tbody>
        </table>
      </div>
    </div>
  </div>

<?php else: ?>
  <!-- EVENTS LISTING TABLE -->
  <div class="admin-card">
    <div class="admin-card-header">
      <div>
        <h3>Live Experiences &amp; Events (<?= count($events) ?>)</h3>
        <p>Active concert tours, sports matches, and multi-tier entertainment shows</p>
      </div>

      <div class="admin-search-bar">
        <form method="get" action="events.php" style="display:flex; gap:10px; flex-wrap:wrap;">
          <input type="text" name="search" class="admin-input" placeholder="Search event, venue, city..." value="<?= h($search) ?>">
          <select name="category" class="admin-select">
            <option value="">All Categories</option>
            <?php foreach ($categories as $cat): ?>
              <option value="<?= h($cat) ?>" <?= $cat_filter === $cat ? 'selected' : '' ?>><?= h($cat) ?></option>
            <?php endforeach; ?>
          </select>
          <button type="submit" class="admin-btn admin-btn-secondary">Filter</button>
          <?php if ($search !== '' || $cat_filter !== ''): ?>
            <a href="events.php" class="admin-btn admin-btn-secondary">Reset</a>
          <?php endif; ?>
        </form>

        <a href="events.php?action=create" class="admin-btn admin-btn-primary">
          <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><line x1="12" y1="5" x2="12" y2="19"></line><line x1="5" y1="12" x2="19" y2="12"></line></svg>
          Add Event
        </a>
      </div>
    </div>

    <div class="table-responsive">
      <table class="admin-table">
        <thead>
          <tr>
            <th>ID</th>
            <th>Event Title</th>
            <th>Category</th>
            <th>Venue &amp; City</th>
            <th>Schedule</th>
            <th>Tiers &amp; Passes</th>
            <th>Status</th>
            <th style="text-align:right;">Actions</th>
          </tr>
        </thead>
        <tbody>
          <?php if (!empty($events)): ?>
            <?php foreach ($events as $ev): 
              $statusBadge = match($ev['status']) {
                'active'   => 'badge-success',
                'upcoming' => 'badge-info',
                'sold_out' => 'badge-danger',
                default    => 'badge-warning',
              };
            ?>
              <tr>
                <td>#<?= (int)$ev['id'] ?></td>
                <td>
                  <strong><?= h($ev['title']) ?></strong>
                </td>
                <td><span class="badge badge-purple"><?= h($ev['category']) ?></span></td>
                <td>
                  <?= h($ev['venue']) ?><br>
                  <strong style="color:#fff;"><?= h($ev['city']) ?></strong>
                </td>
                <td>
                  <?= date('M j, Y', strtotime($ev['event_date'])) ?><br>
                  <span style="font-size:11.5px; color:var(--admin-accent);"><?= h($ev['event_time']) ?></span>
                </td>
                <td>
                  <a href="events.php?manage_tickets=<?= (int)$ev['id'] ?>" class="badge badge-info" style="text-decoration:none;" title="Click to manage tiers">
                    <?= (int)$ev['tiers_count'] ?> Tier(s) &bull; <?= (int)$ev['total_available_seats'] ?> Avail
                  </a>
                </td>
                <td><span class="badge <?= $statusBadge ?>"><?= ucfirst(h($ev['status'])) ?></span></td>
                <td style="text-align:right; white-space:nowrap;">
                  <a href="events.php?manage_tickets=<?= (int)$ev['id'] ?>" class="admin-btn admin-btn-secondary admin-btn-sm">Tiers</a>
                  <a href="events.php?action=edit&id=<?= (int)$ev['id'] ?>" class="admin-btn admin-btn-secondary admin-btn-sm">Edit</a>
                  <form method="post" action="events.php" style="display:inline-block;" onsubmit="return confirm('Are you sure you want to delete this event and all its tickets?')">
                    <input type="hidden" name="csrf_token" value="<?= admin_csrf_token() ?>">
                    <input type="hidden" name="form_action" value="delete_event">
                    <input type="hidden" name="event_id" value="<?= (int)$ev['id'] ?>">
                    <button type="submit" class="admin-btn admin-btn-danger admin-btn-sm">Delete</button>
                  </form>
                </td>
              </tr>
            <?php endforeach; ?>
          <?php else: ?>
            <tr>
              <td colspan="8" style="text-align:center; padding:36px; color:var(--admin-text-muted);">
                No events found matching your filter criteria.
              </td>
            </tr>
          <?php endif; ?>
        </tbody>
      </table>
    </div>
  </div>
<?php endif; ?>

<?php include __DIR__ . '/includes/footer.php'; ?>
