<?php
/**
 * admin/includes/sidebar.php
 * Reusable Admin Navigation Sidebar
 */

$current_page = basename($_SERVER['PHP_SELF']);
$admin = get_current_admin();
?>
<aside class="admin-sidebar" id="adminSidebar">
  <div class="admin-sidebar-header">
    <div class="admin-logo-icon">W</div>
    <div class="admin-logo-text">
      <h2>WAYFARE</h2>
      <span>Control Center</span>
    </div>
  </div>

  <nav class="admin-nav">
    <span class="admin-nav-section-title">Overview</span>
    
    <a href="index.php" class="admin-nav-link <?= $current_page === 'index.php' ? 'active' : '' ?>">
      <svg viewBox="0 0 24 24" fill="none" stroke="currentColor"><rect x="3" y="3" width="7" height="7"></rect><rect x="14" y="3" width="7" height="7"></rect><rect x="14" y="14" width="7" height="7"></rect><rect x="3" y="14" width="7" height="7"></rect></svg>
      Dashboard
    </a>

    <span class="admin-nav-section-title">Inventory &amp; Routes</span>

    <a href="flights.php" class="admin-nav-link <?= $current_page === 'flights.php' ? 'active' : '' ?>">
      <svg viewBox="0 0 24 24" fill="none" stroke="currentColor"><path d="M22 2L11 13"></path><path d="M22 2l-7 20-4-9-9-4 20-7z"></path></svg>
      Flights
    </a>

    <a href="buses.php" class="admin-nav-link <?= $current_page === 'buses.php' ? 'active' : '' ?>">
      <svg viewBox="0 0 24 24" fill="none" stroke="currentColor"><rect x="3" y="4" width="18" height="16" rx="2"></rect><line x1="3" y1="10" x2="21" y2="10"></line><circle cx="7" cy="15" r="1.5"></circle><circle cx="17" cy="15" r="1.5"></circle></svg>
      Buses
    </a>

    <a href="trains.php" class="admin-nav-link <?= $current_page === 'trains.php' ? 'active' : '' ?>">
      <svg viewBox="0 0 24 24" fill="none" stroke="currentColor"><rect x="4" y="3" width="16" height="16" rx="2"></rect><path d="M4 11h16"></path><path d="M12 3v8"></path><path d="M8 19l-3 3"></path><path d="M16 19l3 3"></path></svg>
      Trains
    </a>

    <a href="events.php" class="admin-nav-link <?= $current_page === 'events.php' ? 'active' : '' ?>">
      <svg viewBox="0 0 24 24" fill="none" stroke="currentColor"><rect x="3" y="4" width="18" height="18" rx="2" ry="2"></rect><line x1="16" y1="2" x2="16" y2="6"></line><line x1="8" y1="2" x2="8" y2="6"></line><line x1="3" y1="10" x2="21" y2="10"></line></svg>
      Events
    </a>

    <a href="attractions.php" class="admin-nav-link <?= $current_page === 'attractions.php' ? 'active' : '' ?>">
      <svg viewBox="0 0 24 24" fill="none" stroke="currentColor"><polygon points="1 6 1 22 8 18 16 22 23 18 23 2 16 6 8 2 1 6"></polygon><line x1="8" y1="2" x2="8" y2="18"></line><line x1="16" y1="6" x2="16" y2="22"></line></svg>
      Attractions
    </a>

    <a href="guides.php" class="admin-nav-link <?= $current_page === 'guides.php' ? 'active' : '' ?>">
      <svg viewBox="0 0 24 24" fill="none" stroke="currentColor"><path d="M17 21v-2a4 4 0 0 0-4-4H5a4 4 0 0 0-4 4v2"></path><circle cx="9" cy="7" r="4"></circle><path d="M23 21v-2a4 4 0 0 0-3-3.87"></path><path d="M16 3.13a4 4 0 0 1 0 7.75"></path></svg>
      Tour Guides
    </a>

    <span class="admin-nav-section-title">Sales &amp; Marketing</span>

    <a href="bookings.php" class="admin-nav-link <?= $current_page === 'bookings.php' ? 'active' : '' ?>">
      <svg viewBox="0 0 24 24" fill="none" stroke="currentColor"><path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"></path><polyline points="14 2 14 8 20 8"></polyline><line x1="16" y1="13" x2="8" y2="13"></line><line x1="16" y1="17" x2="8" y2="17"></line><polyline points="10 9 9 9 8 9"></polyline></svg>
      Bookings
    </a>

    <a href="payments.php" class="admin-nav-link <?= $current_page === 'payments.php' ? 'active' : '' ?>">
      <svg viewBox="0 0 24 24" fill="none" stroke="currentColor"><rect x="1" y="4" width="22" height="16" rx="2" ry="2"></rect><line x1="1" y1="10" x2="23" y2="10"></line></svg>
      Payments
    </a>

    <a href="newsletters.php" class="admin-nav-link <?= $current_page === 'newsletters.php' ? 'active' : '' ?>">
      <svg viewBox="0 0 24 24" fill="none" stroke="currentColor"><path d="M4 4h16c1.1 0 2 .9 2 2v12c0 1.1-.9 2-2 2H4c-1.1 0-2-.9-2-2V6c0-1.1.9-2 2-2z"></path><polyline points="22,6 12,13 2,6"></polyline></svg>
      Newsletters
    </a>

    <a href="partners.php" class="admin-nav-link <?= $current_page === 'partners.php' ? 'active' : '' ?>">
      <svg viewBox="0 0 24 24" fill="none" stroke="currentColor"><path d="M16 21v-2a4 4 0 0 0-4-4H5a4 4 0 0 0-4 4v2"></path><circle cx="9" cy="7" r="4"></circle><path d="M23 21v-2a4 4 0 0 0-3-3.87"></path><path d="M16 3.13a4 4 0 0 1 0 7.75"></path></svg>
      Partners
      <?php
      $sidebarPending = (int) $pdo->query("SELECT COUNT(*) FROM partners WHERE status = 'Pending'")->fetchColumn();
      if ($sidebarPending > 0):
      ?>
        <span class="badge badge-warning" style="font-size:10px; padding:2px 6px; margin-left:auto;"><?= $sidebarPending ?></span>
      <?php endif; ?>
    </a>

    <a href="users.php" class="admin-nav-link <?= $current_page === 'users.php' ? 'active' : '' ?>">
      <svg viewBox="0 0 24 24" fill="none" stroke="currentColor"><path d="M20 21v-2a4 4 0 0 0-4-4H8a4 4 0 0 0-4 4v2"></path><circle cx="12" cy="7" r="4"></circle></svg>
      Users
    </a>

    <a href="reports.php" class="admin-nav-link <?= $current_page === 'reports.php' ? 'active' : '' ?>">
      <svg viewBox="0 0 24 24" fill="none" stroke="currentColor"><line x1="18" y1="20" x2="18" y2="10"></line><line x1="12" y1="20" x2="12" y2="4"></line><line x1="6" y1="20" x2="6" y2="14"></line></svg>
      Reports
    </a>
  </nav>

  <div class="admin-sidebar-footer">
    <div class="admin-user-info">
      <div class="admin-avatar"><?= strtoupper(substr($admin['name'] ?? 'A', 0, 1)) ?></div>
      <div class="admin-details">
        <div class="name"><?= h($admin['name'] ?? 'Administrator') ?></div>
        <div class="role">Super Admin</div>
      </div>
    </div>
    <a href="logout.php" class="btn-sidebar-logout">
      <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M9 21H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h4"></path><polyline points="16 17 21 12 16 7"></polyline><line x1="21" y1="12" x2="9" y2="12"></line></svg>
      Sign Out
    </a>
  </div>
</aside>
