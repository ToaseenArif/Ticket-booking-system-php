<?php
/**
 * admin/partners.php
 * Wayfare Partner Applications Management
 */

require_once __DIR__ . '/includes/auth.php';
require_admin();

$page_title = 'Partner Applications';
$page_subtitle = 'Review incoming B2B partnership requests, operator applications, and manage approval status';

$message = '';
$error = '';
$view_id = (int) ($_GET['view'] ?? 0);

// ── Handle Status Actions (Approve / Reject / Reset / Delete) ──
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $csrf = $_POST['csrf_token'] ?? '';
    if (!verify_admin_csrf($csrf)) {
        $error = 'Security verification failed. Please try again.';
    } else {
        $post_action = $_POST['form_action'] ?? '';
        $partner_id  = (int) ($_POST['partner_id'] ?? 0);

        // 1. APPROVE
        if ($post_action === 'approve_partner') {
            $up = $pdo->prepare('UPDATE partners SET status = "Approved" WHERE id = :id');
            $up->execute(['id' => $partner_id]);
            $message = 'Partner application #' . $partner_id . ' marked as Approved.';
        }

        // 2. REJECT
        if ($post_action === 'reject_partner') {
            $up = $pdo->prepare('UPDATE partners SET status = "Rejected" WHERE id = :id');
            $up->execute(['id' => $partner_id]);
            $message = 'Partner application #' . $partner_id . ' marked as Rejected.';
        }

        // 3. RESET TO PENDING
        if ($post_action === 'pending_partner') {
            $up = $pdo->prepare('UPDATE partners SET status = "Pending" WHERE id = :id');
            $up->execute(['id' => $partner_id]);
            $message = 'Partner application #' . $partner_id . ' status reset to Pending.';
        }

        // 4. DELETE
        if ($post_action === 'delete_partner') {
            $del = $pdo->prepare('DELETE FROM partners WHERE id = :id');
            $del->execute(['id' => $partner_id]);
            $message = 'Partner application #' . $partner_id . ' deleted successfully.';
        }
    }
}

// ── Filter & Search Parameters ──
$status_filter = trim($_GET['status'] ?? '');
$search_query  = trim($_GET['search'] ?? '');

$sql = 'SELECT * FROM partners WHERE 1=1';
$params = [];

if ($status_filter !== '' && in_array($status_filter, ['Pending', 'Approved', 'Rejected'], true)) {
    $sql .= ' AND status = :status';
    $params['status'] = $status_filter;
}

if ($search_query !== '') {
    $sql .= ' AND (business_name LIKE :q1 OR contact_person LIKE :q2 OR email LIKE :q3 OR service_type LIKE :q4)';
    $qTerm = '%' . $search_query . '%';
    $params['q1'] = $qTerm;
    $params['q2'] = $qTerm;
    $params['q3'] = $qTerm;
    $params['q4'] = $qTerm;
}

$sql .= ' ORDER BY submitted_at DESC';
$stmt = $pdo->prepare($sql);
$stmt->execute($params);
$partners = $stmt->fetchAll();

// Fetch counts for summary metrics
$countStmt = $pdo->query('
    SELECT 
        COUNT(*) AS total_all,
        SUM(CASE WHEN status = "Pending" THEN 1 ELSE 0 END) AS total_pending,
        SUM(CASE WHEN status = "Approved" THEN 1 ELSE 0 END) AS total_approved,
        SUM(CASE WHEN status = "Rejected" THEN 1 ELSE 0 END) AS total_rejected
    FROM partners
');
$counts = $countStmt->fetch() ?: ['total_all' => 0, 'total_pending' => 0, 'total_approved' => 0, 'total_rejected' => 0];

// If viewing full message
$view_partner = null;
if ($view_id > 0) {
    $vStmt = $pdo->prepare('SELECT * FROM partners WHERE id = :id');
    $vStmt->execute(['id' => $view_id]);
    $view_partner = $vStmt->fetch();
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

<!-- METRIC CARDS -->
<div class="stats-grid">
  <div class="stat-card">
    <div class="stat-info">
      <h4>Total Applications</h4>
      <div class="stat-value"><?= (int)($counts['total_all'] ?? 0) ?></div>
      <div class="stat-sub">All-time received partner proposals</div>
    </div>
    <div class="stat-icon-wrap blue">
      <svg width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M17 21v-2a4 4 0 0 0-4-4H5a4 4 0 0 0-4 4v2"></path><circle cx="9" cy="7" r="4"></circle><path d="M23 21v-2a4 4 0 0 0-3-3.87"></path></svg>
    </div>
  </div>

  <div class="stat-card">
    <div class="stat-info">
      <h4>Pending Review</h4>
      <div class="stat-value" style="color:#fbbf24;"><?= (int)($counts['total_pending'] ?? 0) ?></div>
      <div class="stat-sub">Awaiting administrator decision</div>
    </div>
    <div class="stat-icon-wrap amber">
      <svg width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><circle cx="12" cy="12" r="10"></circle><polyline points="12 6 12 12 16 14"></polyline></svg>
    </div>
  </div>

  <div class="stat-card">
    <div class="stat-info">
      <h4>Approved Partners</h4>
      <div class="stat-value" style="color:#34d399;"><?= (int)($counts['total_approved'] ?? 0) ?></div>
      <div class="stat-sub">Accepted transport &amp; event operators</div>
    </div>
    <div class="stat-icon-wrap green">
      <svg width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M22 11.08V12a10 10 0 1 1-5.93-9.14"></path><polyline points="22 4 12 14.01 9 11.01"></polyline></svg>
    </div>
  </div>

  <div class="stat-card">
    <div class="stat-info">
      <h4>Rejected Applications</h4>
      <div class="stat-value" style="color:#f87171;"><?= (int)($counts['total_rejected'] ?? 0) ?></div>
      <div class="stat-sub">Declined proposals</div>
    </div>
    <div class="stat-icon-wrap rose">
      <svg width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><circle cx="12" cy="12" r="10"></circle><line x1="15" y1="9" x2="9" y2="15"></line><line x1="9" y1="9" x2="15" y2="15"></line></svg>
    </div>
  </div>
</div>

<?php if ($view_partner): ?>
  <!-- VIEW / REVIEW APPLICATION DETAILS MODAL -->
  <div class="admin-card">
    <div class="admin-card-header">
      <div>
        <h3>Proposal Details: <?= h($view_partner['business_name']) ?></h3>
        <p>Submitted by <?= h($view_partner['contact_person']) ?> on <?= date('M j, Y - g:i A', strtotime($view_partner['submitted_at'])) ?></p>
      </div>
      <a href="partners.php" class="admin-btn admin-btn-secondary">&larr; Back to Applications</a>
    </div>

    <div class="admin-card-body">
      <div class="form-grid-3" style="margin-bottom: 20px;">
        <div>
          <label style="font-size:11px; text-transform:uppercase; color:var(--admin-text-dim); font-weight:700;">Business Name</label>
          <p style="font-size:16px; font-weight:700; color:#fff; margin-top:2px;"><?= h($view_partner['business_name']) ?></p>
        </div>
        <div>
          <label style="font-size:11px; text-transform:uppercase; color:var(--admin-text-dim); font-weight:700;">Contact Person</label>
          <p style="font-size:15px; color:#fff; margin-top:2px;"><?= h($view_partner['contact_person']) ?></p>
        </div>
        <div>
          <label style="font-size:11px; text-transform:uppercase; color:var(--admin-text-dim); font-weight:700;">Email Address</label>
          <p style="font-size:15px; color:var(--admin-accent); margin-top:2px;">
            <a href="mailto:<?= h($view_partner['email']) ?>" style="color:inherit; text-decoration:none;"><?= h($view_partner['email']) ?></a>
          </p>
        </div>
        <div>
          <label style="font-size:11px; text-transform:uppercase; color:var(--admin-text-dim); font-weight:700;">Service Category</label>
          <p style="margin-top:4px;"><span class="badge badge-purple"><?= h($view_partner['service_type']) ?></span></p>
        </div>
        <div>
          <label style="font-size:11px; text-transform:uppercase; color:var(--admin-text-dim); font-weight:700;">Application Status</label>
          <p style="margin-top:4px;">
            <?php
            $vBadge = match($view_partner['status']) {
              'Approved' => 'badge-success',
              'Rejected' => 'badge-danger',
              default    => 'badge-warning',
            };
            ?>
            <span class="badge <?= $vBadge ?>"><?= h($view_partner['status']) ?></span>
          </p>
        </div>
      </div>

      <div style="background:#0f172a; border:1px solid var(--admin-border-light); padding:18px; border-radius:10px; margin-bottom:24px;">
        <label style="font-size:12px; text-transform:uppercase; color:var(--admin-accent); font-weight:700; display:block; margin-bottom:6px;">
          Business Proposal &amp; Fleet Overview:
        </label>
        <p style="color:#e2e8f0; line-height:1.6; font-size:14px; white-space:pre-wrap; margin:0;"><?= h($view_partner['message']) ?></p>
      </div>

      <!-- Decision Action Buttons -->
      <div style="display:flex; gap:12px; flex-wrap:wrap;">
        <?php if ($view_partner['status'] !== 'Approved'): ?>
          <form method="post" action="partners.php">
            <input type="hidden" name="csrf_token" value="<?= admin_csrf_token() ?>">
            <input type="hidden" name="form_action" value="approve_partner">
            <input type="hidden" name="partner_id" value="<?= (int)$view_partner['id'] ?>">
            <button type="submit" class="admin-btn admin-btn-primary" style="background:#059669;">
              ✓ Approve Partner Application
            </button>
          </form>
        <?php endif; ?>

        <?php if ($view_partner['status'] !== 'Rejected'): ?>
          <form method="post" action="partners.php">
            <input type="hidden" name="csrf_token" value="<?= admin_csrf_token() ?>">
            <input type="hidden" name="form_action" value="reject_partner">
            <input type="hidden" name="partner_id" value="<?= (int)$view_partner['id'] ?>">
            <button type="submit" class="admin-btn admin-btn-danger">
              ✕ Reject Application
            </button>
          </form>
        <?php endif; ?>

        <?php if ($view_partner['status'] !== 'Pending'): ?>
          <form method="post" action="partners.php">
            <input type="hidden" name="csrf_token" value="<?= admin_csrf_token() ?>">
            <input type="hidden" name="form_action" value="pending_partner">
            <input type="hidden" name="partner_id" value="<?= (int)$view_partner['id'] ?>">
            <button type="submit" class="admin-btn admin-btn-secondary">
              Reset to Pending
            </button>
          </form>
        <?php endif; ?>
      </div>
    </div>
  </div>
<?php endif; ?>

<!-- PARTNER APPLICATIONS TABLE -->
<div class="admin-card">
  <div class="admin-card-header">
    <div style="display:flex; gap:8px; flex-wrap:wrap;">
      <a href="partners.php<?= $search_query ? '?search=' . urlencode($search_query) : '' ?>" class="admin-btn <?= $status_filter === '' ? 'admin-btn-primary' : 'admin-btn-secondary' ?> admin-btn-sm">
        All Applications (<?= (int)$counts['total_all'] ?>)
      </a>
      <a href="partners.php?status=Pending<?= $search_query ? '&search=' . urlencode($search_query) : '' ?>" class="admin-btn <?= $status_filter === 'Pending' ? 'admin-btn-primary' : 'admin-btn-secondary' ?> admin-btn-sm">
        Pending (<?= (int)$counts['total_pending'] ?>)
      </a>
      <a href="partners.php?status=Approved<?= $search_query ? '&search=' . urlencode($search_query) : '' ?>" class="admin-btn <?= $status_filter === 'Approved' ? 'admin-btn-primary' : 'admin-btn-secondary' ?> admin-btn-sm">
        Approved (<?= (int)$counts['total_approved'] ?>)
      </a>
      <a href="partners.php?status=Rejected<?= $search_query ? '&search=' . urlencode($search_query) : '' ?>" class="admin-btn <?= $status_filter === 'Rejected' ? 'admin-btn-primary' : 'admin-btn-secondary' ?> admin-btn-sm">
        Rejected (<?= (int)$counts['total_rejected'] ?>)
      </a>
    </div>

    <form method="get" action="partners.php" style="display:flex; gap:10px;">
      <?php if ($status_filter): ?>
        <input type="hidden" name="status" value="<?= h($status_filter) ?>">
      <?php endif; ?>
      <input type="text" name="search" class="admin-input" placeholder="Search business, contact, email..." value="<?= h($search_query) ?>">
      <button type="submit" class="admin-btn admin-btn-secondary">Search</button>
      <?php if ($search_query !== '' || $status_filter !== ''): ?>
        <a href="partners.php" class="admin-btn admin-btn-secondary">Reset</a>
      <?php endif; ?>
    </form>
  </div>

  <div class="table-responsive">
    <table class="admin-table">
      <thead>
        <tr>
          <th>ID</th>
          <th>Business Name</th>
          <th>Contact Person</th>
          <th>Email Address</th>
          <th>Service Category</th>
          <th>Submission Date</th>
          <th>Status</th>
          <th style="text-align:right;">Actions</th>
        </tr>
      </thead>
      <tbody>
        <?php if (!empty($partners)): ?>
          <?php foreach ($partners as $p): 
            $statusClass = match($p['status']) {
              'Approved' => 'badge-success',
              'Rejected' => 'badge-danger',
              default    => 'badge-warning',
            };
          ?>
            <tr>
              <td>#<?= (int)$p['id'] ?></td>
              <td>
                <strong style="color:#fff; font-size:14px;"><?= h($p['business_name']) ?></strong>
              </td>
              <td><?= h($p['contact_person']) ?></td>
              <td>
                <a href="mailto:<?= h($p['email']) ?>" style="color:var(--admin-accent); text-decoration:none;"><?= h($p['email']) ?></a>
              </td>
              <td><span class="badge badge-purple"><?= h($p['service_type']) ?></span></td>
              <td><?= date('M j, Y - g:i A', strtotime($p['submitted_at'])) ?></td>
              <td><span class="badge <?= $statusClass ?>"><?= h($p['status']) ?></span></td>
              <td style="text-align:right; white-space:nowrap;">
                <a href="partners.php?view=<?= (int)$p['id'] ?><?= $status_filter ? '&status=' . urlencode($status_filter) : '' ?>" class="admin-btn admin-btn-secondary admin-btn-sm" title="Review Proposal">Review</a>

                <?php if ($p['status'] !== 'Approved'): ?>
                  <form method="post" action="partners.php" style="display:inline-block;">
                    <input type="hidden" name="csrf_token" value="<?= admin_csrf_token() ?>">
                    <input type="hidden" name="form_action" value="approve_partner">
                    <input type="hidden" name="partner_id" value="<?= (int)$p['id'] ?>">
                    <button type="submit" class="admin-btn admin-btn-sm" style="background:rgba(16,185,129,0.2); color:#6ee7b7; border:1px solid rgba(16,185,129,0.3);" title="Approve Application">Approve</button>
                  </form>
                <?php endif; ?>

                <?php if ($p['status'] !== 'Rejected'): ?>
                  <form method="post" action="partners.php" style="display:inline-block;">
                    <input type="hidden" name="csrf_token" value="<?= admin_csrf_token() ?>">
                    <input type="hidden" name="form_action" value="reject_partner">
                    <input type="hidden" name="partner_id" value="<?= (int)$p['id'] ?>">
                    <button type="submit" class="admin-btn admin-btn-sm" style="background:rgba(239,68,68,0.2); color:#fca5a5; border:1px solid rgba(239,68,68,0.3);" title="Reject Application">Reject</button>
                  </form>
                <?php endif; ?>

                <form method="post" action="partners.php" style="display:inline-block;" onsubmit="return confirm('Permanently delete this partner application?')">
                  <input type="hidden" name="csrf_token" value="<?= admin_csrf_token() ?>">
                  <input type="hidden" name="form_action" value="delete_partner">
                  <input type="hidden" name="partner_id" value="<?= (int)$p['id'] ?>">
                  <button type="submit" class="admin-btn admin-btn-danger admin-btn-sm">Delete</button>
                </form>
              </td>
            </tr>
          <?php endforeach; ?>
        <?php else: ?>
          <tr>
            <td colspan="8" style="text-align:center; padding:36px; color:var(--admin-text-muted);">
              No partner applications found matching your filter criteria.
            </td>
          </tr>
        <?php endif; ?>
      </tbody>
    </table>
  </div>
</div>

<?php include __DIR__ . '/includes/footer.php'; ?>
