<?php
/**
 * admin/users.php
 * Wayfare User Management
 */

require_once __DIR__ . '/includes/auth.php';
require_admin();

$page_title = 'User Management';
$page_subtitle = 'View, search, and manage registered customers and administrative accounts';

$message = '';
$error = '';
$action = $_GET['action'] ?? 'list';
$edit_id = (int) ($_GET['id'] ?? 0);
$view_user_id = (int) ($_GET['view_bookings'] ?? 0);

// ── CSRF Protection on POST actions ──
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $csrf = $_POST['csrf_token'] ?? '';
    if (!verify_admin_csrf($csrf)) {
        $error = 'Security check failed. Please submit the form again.';
    } else {
        $post_action = $_POST['form_action'] ?? '';

        // ── 1. ADD USER ──
        if ($post_action === 'create_user') {
            $name     = trim($_POST['name'] ?? '');
            $email    = trim($_POST['email'] ?? '');
            $password = trim($_POST['password'] ?? '');
            $role     = trim($_POST['role'] ?? 'user');

            if (!in_array($role, ['user', 'admin'], true)) {
                $role = 'user';
            }

            if ($name === '' || $email === '' || $password === '') {
                $error = 'Please fill in all required fields.';
            } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
                $error = 'Please provide a valid email address.';
            } elseif (strlen($password) < 6) {
                $error = 'Password must be at least 6 characters long.';
            } else {
                $chk = $pdo->prepare('SELECT id FROM users WHERE email = :email');
                $chk->execute(['email' => $email]);
                if ($chk->fetch()) {
                    $error = 'An account with that email already exists.';
                } else {
                    $ins = $pdo->prepare('INSERT INTO users (name, email, role, password_hash) VALUES (:name, :email, :role, :hash)');
                    $ins->execute([
                        'name'  => $name,
                        'email' => $email,
                        'role'  => $role,
                        'hash'  => password_hash($password, PASSWORD_DEFAULT),
                    ]);
                    $message = 'User account for "' . h($name) . '" created successfully.';
                    $action = 'list';
                }
            }
        }

        // ── 2. EDIT USER ──
        if ($post_action === 'update_user') {
            $user_id  = (int) ($_POST['user_id'] ?? 0);
            $name     = trim($_POST['name'] ?? '');
            $email    = trim($_POST['email'] ?? '');
            $role     = trim($_POST['role'] ?? 'user');
            $password = trim($_POST['password'] ?? '');

            if (!in_array($role, ['user', 'admin'], true)) {
                $role = 'user';
            }

            if ($user_id <= 0 || $name === '' || $email === '') {
                $error = 'Please provide a valid name and email address.';
            } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
                $error = 'Please provide a valid email address.';
            } else {
                // Ensure email is not taken by another user
                $chk = $pdo->prepare('SELECT id FROM users WHERE email = :email AND id != :id');
                $chk->execute(['email' => $email, 'id' => $user_id]);
                if ($chk->fetch()) {
                    $error = 'That email address is already in use by another account.';
                } else {
                    if ($password !== '') {
                        if (strlen($password) < 6) {
                            $error = 'New password must be at least 6 characters.';
                        } else {
                            $up = $pdo->prepare('UPDATE users SET name = :name, email = :email, role = :role, password_hash = :hash WHERE id = :id');
                            $up->execute([
                                'name'  => $name,
                                'email' => $email,
                                'role'  => $role,
                                'hash'  => password_hash($password, PASSWORD_DEFAULT),
                                'id'    => $user_id,
                            ]);
                            $message = 'User and password updated successfully.';
                            $action = 'list';
                        }
                    } else {
                        $up = $pdo->prepare('UPDATE users SET name = :name, email = :email, role = :role WHERE id = :id');
                        $up->execute([
                            'name'  => $name,
                            'email' => $email,
                            'role'  => $role,
                            'id'    => $user_id,
                        ]);
                        $message = 'User profile updated successfully.';
                        $action = 'list';
                    }
                }
            }
        }

        // ── 3. DELETE USER ──
        if ($post_action === 'delete_user') {
            $user_id = (int) ($_POST['user_id'] ?? 0);
            if ($user_id === (int)$_SESSION['admin_id']) {
                $error = 'Security Alert: You cannot delete your own active administrator account.';
            } else {
                $del = $pdo->prepare('DELETE FROM users WHERE id = :id');
                $del->execute(['id' => $user_id]);
                $message = 'User account and associated records deleted successfully.';
                $action = 'list';
            }
        }
    }
}

// ── Search and Filters ──
$search_query = trim($_GET['search'] ?? '');
$role_filter  = trim($_GET['role'] ?? '');

$sql = 'SELECT id, name, email, role, created_at FROM users WHERE 1=1';
$params = [];

if ($search_query !== '') {
    $sql .= ' AND (name LIKE :q1 OR email LIKE :q2)';
    $qTerm = '%' . $search_query . '%';
    $params['q1'] = $qTerm;
    $params['q2'] = $qTerm;
}

if ($role_filter !== '' && in_array($role_filter, ['user', 'admin'], true)) {
    $sql .= ' AND role = :role';
    $params['role'] = $role_filter;
}

$sql .= ' ORDER BY id DESC';
$stmt = $pdo->prepare($sql);
$stmt->execute($params);
$users = $stmt->fetchAll();

// If editing a user, load record
$edit_user = null;
if ($action === 'edit' && $edit_id > 0) {
    $eStmt = $pdo->prepare('SELECT id, name, email, role FROM users WHERE id = :id');
    $eStmt->execute(['id' => $edit_id]);
    $edit_user = $eStmt->fetch();
    if (!$edit_user) {
        $error = 'User not found.';
        $action = 'list';
    }
}

// If viewing a user's bookings, fetch both transport and event bookings
$user_transport_bookings = [];
$user_event_bookings = [];
$view_user = null;
if ($view_user_id > 0) {
    $uStmt = $pdo->prepare('SELECT id, name, email, role FROM users WHERE id = :id');
    $uStmt->execute(['id' => $view_user_id]);
    $view_user = $uStmt->fetch();

    if ($view_user) {
        $tbStmt = $pdo->prepare('
            SELECT b.*, r.type, r.from_city, r.to_city, r.operator, r.price 
            FROM bookings b 
            JOIN routes r ON b.route_id = r.id 
            WHERE b.user_id = :uid 
            ORDER BY b.booked_at DESC
        ');
        $tbStmt->execute(['uid' => $view_user_id]);
        $user_transport_bookings = $tbStmt->fetchAll();

        $ebStmt = $pdo->prepare('
            SELECT eb.*, e.title AS event_title, et.ticket_type 
            FROM event_bookings eb 
            JOIN events e ON eb.event_id = e.id 
            JOIN event_tickets et ON eb.ticket_id = et.id 
            WHERE eb.user_id = :uid 
            ORDER BY eb.booked_at DESC
        ');
        $ebStmt->execute(['uid' => $view_user_id]);
        $user_event_bookings = $ebStmt->fetchAll();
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
  <!-- CREATE / EDIT USER FORM -->
  <div class="admin-card">
    <div class="admin-card-header">
      <div>
        <h3><?= $action === 'create' ? 'Create New User Account' : 'Edit User Profile' ?></h3>
        <p><?= $action === 'create' ? 'Add a new customer or administrator account' : 'Modify user credentials and privileges' ?></p>
      </div>
      <a href="users.php" class="admin-btn admin-btn-secondary">&larr; Back to Users List</a>
    </div>

    <div class="admin-card-body">
      <form method="post" action="users.php">
        <input type="hidden" name="csrf_token" value="<?= admin_csrf_token() ?>">
        <input type="hidden" name="form_action" value="<?= $action === 'create' ? 'create_user' : 'update_user' ?>">
        <?php if ($action === 'edit'): ?>
          <input type="hidden" name="user_id" value="<?= (int) $edit_user['id'] ?>">
        <?php endif; ?>

        <div class="form-grid-2">
          <div class="form-group">
            <label for="name">Full Name *</label>
            <input type="text" id="name" name="name" class="admin-input" value="<?= h($edit_user['name'] ?? '') ?>" placeholder="e.g. John Doe" required>
          </div>

          <div class="form-group">
            <label for="email">Email Address *</label>
            <input type="email" id="email" name="email" class="admin-input" value="<?= h($edit_user['email'] ?? '') ?>" placeholder="user@example.com" required>
          </div>

          <div class="form-group">
            <label for="role">Account Role *</label>
            <select id="role" name="role" class="admin-select" required>
              <option value="user" <?= ($edit_user['role'] ?? 'user') === 'user' ? 'selected' : '' ?>>Customer (User)</option>
              <option value="admin" <?= ($edit_user['role'] ?? '') === 'admin' ? 'selected' : '' ?>>Administrator (Full Admin Access)</option>
            </select>
          </div>

          <div class="form-group">
            <label for="password">Password <?= $action === 'edit' ? '(Leave blank to keep unchanged)' : '*' ?></label>
            <input type="password" id="password" name="password" class="admin-input" placeholder="<?= $action === 'edit' ? 'Enter new password or leave blank' : 'Minimum 6 characters' ?>" <?= $action === 'create' ? 'required' : '' ?>>
          </div>
        </div>

        <div style="margin-top: 16px; display:flex; gap:12px;">
          <button type="submit" class="admin-btn admin-btn-primary">
            <?= $action === 'create' ? 'Create User Account' : 'Save Changes' ?>
          </button>
          <a href="users.php" class="admin-btn admin-btn-secondary">Cancel</a>
        </div>
      </form>
    </div>
  </div>

<?php elseif ($view_user): ?>
  <!-- VIEW USER'S BOOKINGS MODAL/CARD -->
  <div class="admin-card">
    <div class="admin-card-header">
      <div>
        <h3>Bookings for <?= h($view_user['name']) ?> (<?= h($view_user['email']) ?>)</h3>
        <p>Account Type: <span class="badge <?= $view_user['role'] === 'admin' ? 'badge-purple' : 'badge-info' ?>"><?= strtoupper(h($view_user['role'])) ?></span></p>
      </div>
      <a href="users.php" class="admin-btn admin-btn-secondary">&larr; Back to Users</a>
    </div>

    <div class="admin-card-body">
      <h4 style="margin-bottom: 12px; color:var(--admin-accent); font-size:15px;">Transport Bookings (<?= count($user_transport_bookings) ?>)</h4>
      <div class="table-responsive" style="margin-bottom: 30px;">
        <table class="admin-table">
          <thead>
            <tr>
              <th>Ref ID</th>
              <th>Type</th>
              <th>Route</th>
              <th>Travel Date</th>
              <th>Seats</th>
              <th>Class</th>
              <th>Booked On</th>
            </tr>
          </thead>
          <tbody>
            <?php if (!empty($user_transport_bookings)): ?>
              <?php foreach ($user_transport_bookings as $tb): 
                $ref = 'WF-' . strtoupper(substr($tb['type'], 0, 2)) . '-' . str_pad($tb['id'], 6, '0', STR_PAD_LEFT);
              ?>
                <tr>
                  <td><code><?= h($ref) ?></code></td>
                  <td><span class="badge badge-info"><?= ucfirst(h($tb['type'])) ?></span></td>
                  <td><strong><?= h($tb['from_city']) ?> &rarr; <?= h($tb['to_city']) ?></strong></td>
                  <td><?= $tb['travel_date'] ? date('M j, Y', strtotime($tb['travel_date'])) : 'Flexible' ?></td>
                  <td><?= h($tb['seat_numbers'] ?: 'Standard') ?></td>
                  <td><?= h($tb['travel_class']) ?></td>
                  <td><?= date('M j, Y - g:i A', strtotime($tb['booked_at'])) ?></td>
                </tr>
              <?php endforeach; ?>
            <?php else: ?>
              <tr><td colspan="7" style="text-align:center; padding:18px; color:var(--admin-text-muted);">No transport bookings found for this customer.</td></tr>
            <?php endif; ?>
          </tbody>
        </table>
      </div>

      <h4 style="margin-bottom: 12px; color:var(--admin-accent); font-size:15px;">Event Passes (<?= count($user_event_bookings) ?>)</h4>
      <div class="table-responsive">
        <table class="admin-table">
          <thead>
            <tr>
              <th>Access Code</th>
              <th>Event Title</th>
              <th>Ticket Tier</th>
              <th>Quantity</th>
              <th>Total Paid</th>
              <th>Booked On</th>
            </tr>
          </thead>
          <tbody>
            <?php if (!empty($user_event_bookings)): ?>
              <?php foreach ($user_event_bookings as $eb): ?>
                <tr>
                  <td><code style="color:var(--admin-accent);"><?= h($eb['booking_code']) ?></code></td>
                  <td><strong><?= h($eb['event_title']) ?></strong></td>
                  <td><?= h($eb['ticket_type']) ?></td>
                  <td><?= (int)$eb['quantity'] ?> pax</td>
                  <td><strong>Rs <?= number_format($eb['total_price']) ?></strong></td>
                  <td><?= date('M j, Y - g:i A', strtotime($eb['booked_at'])) ?></td>
                </tr>
              <?php endforeach; ?>
            <?php else: ?>
              <tr><td colspan="6" style="text-align:center; padding:18px; color:var(--admin-text-muted);">No event passes booked by this customer.</td></tr>
            <?php endif; ?>
          </tbody>
        </table>
      </div>
    </div>
  </div>

<?php else: ?>
  <!-- USERS LISTING & SEARCH -->
  <div class="admin-card">
    <div class="admin-card-header">
      <div>
        <h3>Registered Accounts (<?= count($users) ?>)</h3>
        <p>Manage all customer and administrative users</p>
      </div>

      <div class="admin-search-bar">
        <form method="get" action="users.php" style="display:flex; gap:10px; flex-wrap:wrap;">
          <input type="text" name="search" class="admin-input" placeholder="Search by name or email..." value="<?= h($search_query) ?>">
          <select name="role" class="admin-select">
            <option value="">All Roles</option>
            <option value="user" <?= $role_filter === 'user' ? 'selected' : '' ?>>Customers Only</option>
            <option value="admin" <?= $role_filter === 'admin' ? 'selected' : '' ?>>Admins Only</option>
          </select>
          <button type="submit" class="admin-btn admin-btn-secondary">Search</button>
          <?php if ($search_query !== '' || $role_filter !== ''): ?>
            <a href="users.php" class="admin-btn admin-btn-secondary">Reset</a>
          <?php endif; ?>
        </form>

        <a href="users.php?action=create" class="admin-btn admin-btn-primary">
          <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><line x1="12" y1="5" x2="12" y2="19"></line><line x1="5" y1="12" x2="19" y2="12"></line></svg>
          Add New User
        </a>
      </div>
    </div>

    <div class="table-responsive">
      <table class="admin-table">
        <thead>
          <tr>
            <th>ID</th>
            <th>Name</th>
            <th>Email</th>
            <th>Role</th>
            <th>Registration Date</th>
            <th style="text-align:right;">Actions</th>
          </tr>
        </thead>
        <tbody>
          <?php if (!empty($users)): ?>
            <?php foreach ($users as $u): ?>
              <tr>
                <td>#<?= (int)$u['id'] ?></td>
                <td>
                  <strong><?= h($u['name']) ?></strong>
                  <?php if ((int)$u['id'] === (int)$_SESSION['admin_id']): ?>
                    <span style="font-size:10px; color:var(--admin-accent); font-weight:700; margin-left:4px;">(YOU)</span>
                  <?php endif; ?>
                </td>
                <td><?= h($u['email']) ?></td>
                <td>
                  <span class="badge <?= $u['role'] === 'admin' ? 'badge-purple' : 'badge-info' ?>">
                    <?= strtoupper(h($u['role'])) ?>
                  </span>
                </td>
                <td><?= date('M j, Y', strtotime($u['created_at'])) ?></td>
                <td style="text-align:right; white-space:nowrap;">
                  <a href="users.php?view_bookings=<?= (int)$u['id'] ?>" class="admin-btn admin-btn-secondary admin-btn-sm" title="View Customer Bookings">Bookings</a>
                  <a href="users.php?action=edit&id=<?= (int)$u['id'] ?>" class="admin-btn admin-btn-secondary admin-btn-sm" title="Edit User">Edit</a>
                  <?php if ((int)$u['id'] !== (int)$_SESSION['admin_id']): ?>
                    <form method="post" action="users.php" style="display:inline-block;" onsubmit="return confirm('Are you sure you want to permanently delete this user account? All their bookings will also be removed.')">
                      <input type="hidden" name="csrf_token" value="<?= admin_csrf_token() ?>">
                      <input type="hidden" name="form_action" value="delete_user">
                      <input type="hidden" name="user_id" value="<?= (int)$u['id'] ?>">
                      <button type="submit" class="admin-btn admin-btn-danger admin-btn-sm">Delete</button>
                    </form>
                  <?php endif; ?>
                </td>
              </tr>
            <?php endforeach; ?>
          <?php else: ?>
            <tr>
              <td colspan="6" style="text-align:center; padding:36px; color:var(--admin-text-muted);">
                No users found matching your search criteria.
              </td>
            </tr>
          <?php endif; ?>
        </tbody>
      </table>
    </div>
  </div>
<?php endif; ?>

<?php include __DIR__ . '/includes/footer.php'; ?>
