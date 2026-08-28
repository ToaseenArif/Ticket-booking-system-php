<?php
/**
 * admin/index.php
 * Wayfare Master Admin Dashboard
 */

require_once __DIR__ . '/includes/auth.php';
require_admin();

$page_title = 'Dashboard Overview';
$page_subtitle = 'Live analytics, metrics, and inventory snapshot';

// ── 1. USERS COUNT ──
$uStmt = $pdo->query("SELECT COUNT(*) FROM users WHERE role = 'user'");
$total_users = (int) $uStmt->fetchColumn();

// ── 2. TRANSPORT BOOKINGS & BREAKDOWN ──
$tStmt = $pdo->query("
    SELECT 
        COUNT(b.id) AS total_transport,
        SUM(CASE WHEN r.type = 'flight' THEN 1 ELSE 0 END) AS flight_bookings,
        SUM(CASE WHEN r.type = 'bus' THEN 1 ELSE 0 END) AS bus_bookings,
        SUM(CASE WHEN r.type = 'train' THEN 1 ELSE 0 END) AS train_bookings
    FROM bookings b
    JOIN routes r ON b.route_id = r.id
");
$transport_stats = $tStmt->fetch() ?: ['total_transport' => 0, 'flight_bookings' => 0, 'bus_bookings' => 0, 'train_bookings' => 0];

$flight_bookings = (int) ($transport_stats['flight_bookings'] ?? 0);
$bus_bookings    = (int) ($transport_stats['bus_bookings'] ?? 0);
$train_bookings  = (int) ($transport_stats['train_bookings'] ?? 0);
$transport_total = (int) ($transport_stats['total_transport'] ?? 0);

// ── 3. EVENT BOOKINGS ──
$eStmt = $pdo->query("
    SELECT 
        COUNT(*), 
        COALESCE(SUM(CASE WHEN status = 'cancelled' THEN cancellation_fee ELSE total_price END), 0) 
    FROM event_bookings
");
$event_row = $eStmt->fetch(PDO::FETCH_NUM);
$event_bookings = (int) ($event_row[0] ?? 0);
$event_revenue  = (float) ($event_row[1] ?? 0);

$total_bookings = $transport_total + $event_bookings;

// ── 4. TRANSPORT REVENUE CALCULATION ──
$trStmt = $pdo->query("
    SELECT b.travel_class, b.seat_numbers, b.total_price, b.status, b.cancellation_fee, r.price, r.type
    FROM bookings b
    JOIN routes r ON b.route_id = r.id
");
$transport_revenue = 0.0;
while ($row = $trStmt->fetch()) {
    $price = (float) $row['total_price'];
    if ($price <= 0) {
        $basePrice = (float) $row['price'];
        $multiplier = 1.0;
        if ($row['travel_class'] === 'Business' && $row['type'] === 'flight') $multiplier = 1.85;
        elseif ($row['travel_class'] === 'Business' && $row['type'] === 'train') $multiplier = 1.45;
        elseif ($row['travel_class'] === 'AC Sleeper') $multiplier = 1.95;
        elseif ($row['travel_class'] === 'First Class') $multiplier = 2.4;

        $seats = !empty($row['seat_numbers']) ? count(explode(',', $row['seat_numbers'])) : 1;
        $price = ($basePrice * $multiplier * $seats);
    }

    if ($row['status'] === 'cancelled') {
        $fee = (float) $row['cancellation_fee'] > 0 ? (float) $row['cancellation_fee'] : round($price * 0.30, 2);
        $transport_revenue += $fee;
    } else {
        $transport_revenue += $price;
    }
}

$total_revenue = $transport_revenue + $event_revenue;

// ── 5. INVENTORY TOTALS ──
$invStmt = $pdo->query("
    SELECT 
        SUM(CASE WHEN type = 'flight' THEN 1 ELSE 0 END) AS total_flights,
        SUM(CASE WHEN type = 'bus' THEN 1 ELSE 0 END) AS total_buses,
        SUM(CASE WHEN type = 'train' THEN 1 ELSE 0 END) AS total_trains
    FROM routes
");
$inv = $invStmt->fetch() ?: [];

$evtCountStmt = $pdo->query("SELECT COUNT(*) FROM events");
$total_events = (int) $evtCountStmt->fetchColumn();

// ── ATTRACTIONS & GUIDES METRICS ──
$total_attractions = (int) $pdo->query("SELECT COUNT(*) FROM attractions")->fetchColumn();
$total_guides      = (int) $pdo->query("SELECT COUNT(*) FROM guides")->fetchColumn();

$gStats = $pdo->query("SELECT COUNT(*), COALESCE(SUM(guide_fee), 0) FROM guide_bookings WHERE status != 'cancelled'")->fetch(PDO::FETCH_NUM);
$guide_bookings_cnt = (int)($gStats[0] ?? 0);
$guide_revenue      = (float)($gStats[1] ?? 0);

$total_bookings += $guide_bookings_cnt;
$total_revenue  += $guide_revenue;

// ── NEWSLETTERS & SUBSCRIBERS METRICS ──
$total_subscribers = (int) $pdo->query("SELECT COUNT(*) FROM newsletter_subscribers")->fetchColumn();
$total_newsletters = (int) $pdo->query("SELECT COUNT(*) FROM newsletters")->fetchColumn();

// ── 6. RECENT TRANSPORT BOOKINGS ──
$recentTrStmt = $pdo->query("
    SELECT b.id, b.travel_date, b.seat_numbers, b.travel_class, b.booked_at,
           r.type, r.from_city, r.to_city, r.operator, r.price,
           u.name AS user_name, u.email AS user_email
    FROM bookings b
    JOIN routes r ON b.route_id = r.id
    JOIN users u ON b.user_id = u.id
    ORDER BY b.booked_at DESC
    LIMIT 5
");
$recent_transport = $recentTrStmt->fetchAll();

// ── 7. RECENT EVENT BOOKINGS ──
$recentEvStmt = $pdo->query("
    SELECT eb.id, eb.booking_code, eb.quantity, eb.total_price, eb.booked_at,
           e.title AS event_title, et.ticket_type,
           u.name AS user_name, u.email AS user_email
    FROM event_bookings eb
    JOIN events e ON eb.event_id = e.id
    JOIN event_tickets et ON eb.ticket_id = et.id
    JOIN users u ON eb.user_id = u.id
    ORDER BY eb.booked_at DESC
    LIMIT 5
");
$recent_events = $recentEvStmt->fetchAll();

// ── 8. RECENT USERS ──
$recentUserStmt = $pdo->query("
    SELECT id, name, email, role, created_at
    FROM users
    ORDER BY created_at DESC
    LIMIT 5
");
$recent_users = $recentUserStmt->fetchAll();

require_once __DIR__ . '/includes/header.php';
?>

<div class="admin-topbar">
  <div class="admin-topbar-title">
    <h1><?= h($page_title) ?></h1>
    <p><?= h($page_subtitle) ?></p>
  </div>
  <div class="admin-topbar-actions">
    <a href="newsletters.php?action=create" class="btn btn-secondary">✉️ Compose Newsletter</a>
    <a href="bookings.php" class="btn btn-primary">View All Bookings</a>
  </div>
</div>

<!-- KEY PERFORMANCE STATS -->
<div class="stats-grid">
  <div class="stat-card">
    <div class="stat-info">
      <h4>Total Revenue</h4>
      <div class="stat-value">Rs <?= number_format($total_revenue) ?></div>
      <div class="stat-sub">Transport: Rs <?= number_format($transport_revenue) ?> &bull; Events: Rs <?= number_format($event_revenue) ?></div>
    </div>
    <div class="stat-icon-wrap green">
      <svg width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><line x1="12" y1="1" x2="12" y2="23"></line><path d="M17 5H9.5a3.5 3.5 0 0 0 0 7h5a3.5 3.5 0 0 1 0 7H6"></path></svg>
    </div>
  </div>

  <div class="stat-card">
    <div class="stat-info">
      <h4>Total Bookings</h4>
      <div class="stat-value"><?= number_format($total_bookings) ?></div>
      <div class="stat-sub"><?= $transport_total ?> Transport &bull; <?= $event_bookings ?> Event Passes</div>
    </div>
    <div class="stat-icon-wrap blue">
      <svg width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"></path><polyline points="14 2 14 8 20 8"></polyline><line x1="16" y1="13" x2="8" y2="13"></line><line x1="16" y1="17" x2="8" y2="17"></line></svg>
    </div>
  </div>

  <div class="stat-card">
    <div class="stat-info">
      <h4>Registered Customers</h4>
      <div class="stat-value"><?= number_format($total_users) ?></div>
      <div class="stat-sub">Active registered user accounts</div>
    </div>
    <div class="stat-icon-wrap purple">
      <svg width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M17 21v-2a4 4 0 0 0-4-4H5a4 4 0 0 0-4 4v2"></path><circle cx="9" cy="7" r="4"></circle><path d="M23 21v-2a4 4 0 0 0-3-3.87"></path><path d="M16 3.13a4 4 0 0 1 0 7.75"></path></svg>
    </div>
  </div>

  <div class="stat-card">
    <div class="stat-info">
      <h4>Newsletter Subscribers</h4>
      <div class="stat-value"><?= number_format($total_subscribers) ?></div>
      <div class="stat-sub"><?= $total_newsletters ?> Campaigns Created</div>
    </div>
    <div class="stat-icon-wrap amber">
      <svg width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M4 4h16c1.1 0 2 .9 2 2v12c0 1.1-.9 2-2 2H4c-1.1 0-2-.9-2-2V6c0-1.1.9-2 2-2z"></path><polyline points="22,6 12,13 2,6"></polyline></svg>
    </div>
  </div>
</div>

<!-- CATEGORY BREAKDOWN METRICS -->
<div class="stats-grid" style="margin-bottom:28px;">
  <div class="stat-card">
    <div class="stat-info">
      <h4>Flight Bookings</h4>
      <div class="stat-value"><?= $flight_bookings ?></div>
      <div class="stat-sub"><?= (int)($inv['total_flights'] ?? 0) ?> active flight routes</div>
    </div>
    <div class="stat-icon-wrap blue">
      <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M22 2L11 13"></path><path d="M22 2l-7 20-4-9-9-4 20-7z"></path></svg>
    </div>
  </div>

  <div class="stat-card">
    <div class="stat-info">
      <h4>Bus Bookings</h4>
      <div class="stat-value"><?= $bus_bookings ?></div>
      <div class="stat-sub"><?= (int)($inv['total_buses'] ?? 0) ?> active bus routes</div>
    </div>
    <div class="stat-icon-wrap purple">
      <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><rect x="3" y="4" width="18" height="16" rx="2"></rect><line x1="3" y1="10" x2="21" y2="10"></line><circle cx="7" cy="15" r="1.5"></circle><circle cx="17" cy="15" r="1.5"></circle></svg>
    </div>
  </div>

  <div class="stat-card">
    <div class="stat-info">
      <h4>Train Bookings</h4>
      <div class="stat-value"><?= $train_bookings ?></div>
      <div class="stat-sub"><?= (int)($inv['total_trains'] ?? 0) ?> active train routes</div>
    </div>
    <div class="stat-icon-wrap amber">
      <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><rect x="4" y="3" width="16" height="16" rx="2"></rect><path d="M4 11h16"></path><path d="M12 3v8"></path><path d="M8 19l-3 3"></path><path d="M16 19l3 3"></path></svg>
    </div>
  </div>

  <div class="stat-card">
    <div class="stat-info">
      <h4>Event Passes</h4>
      <div class="stat-value"><?= $event_bookings ?></div>
      <div class="stat-sub"><?= $total_events ?> Active live events</div>
    </div>
    <div class="stat-icon-wrap rose">
      <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><rect x="3" y="4" width="18" height="18" rx="2" ry="2"></rect><line x1="16" y1="2" x2="16" y2="6"></line><line x1="8" y1="2" x2="8" y2="6"></line></svg>
    </div>
  </div>
</div>

<!-- ATTRACTIONS & TOUR GUIDES METRICS -->
<div class="stats-grid" style="margin-bottom:28px;">
  <div class="stat-card">
    <div class="stat-info">
      <h4>Total Attractions</h4>
      <div class="stat-value"><?= $total_attractions ?></div>
      <div class="stat-sub">Sights &amp; cultural landmarks</div>
    </div>
    <div class="stat-icon-wrap blue">
      <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><polygon points="1 6 1 22 8 18 16 22 23 18 23 2 16 6 8 2 1 6"></polygon><line x1="8" y1="2" x2="8" y2="18"></line><line x1="16" y1="6" x2="16" y2="22"></line></svg>
    </div>
  </div>

  <div class="stat-card">
    <div class="stat-info">
      <h4>Total Tour Guides</h4>
      <div class="stat-value"><?= $total_guides ?></div>
      <div class="stat-sub">Certified regional guides</div>
    </div>
    <div class="stat-icon-wrap green">
      <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M17 21v-2a4 4 0 0 0-4-4H5a4 4 0 0 0-4 4v2"></path><circle cx="9" cy="7" r="4"></circle><path d="M23 21v-2a4 4 0 0 0-3-3.87"></path><path d="M16 3.13a4 4 0 0 1 0 7.75"></path></svg>
    </div>
  </div>

  <div class="stat-card">
    <div class="stat-info">
      <h4>Guide Bookings</h4>
      <div class="stat-value"><?= $guide_bookings_cnt ?></div>
      <div class="stat-sub">Private guided tours hired</div>
    </div>
    <div class="stat-icon-wrap purple">
      <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"></path><polyline points="14 2 14 8 20 8"></polyline><line x1="16" y1="13" x2="8" y2="13"></line><line x1="16" y1="17" x2="8" y2="17"></line></svg>
    </div>
  </div>

  <div class="stat-card">
    <div class="stat-info">
      <h4>Guide Revenue</h4>
      <div class="stat-value">Rs <?= number_format($guide_revenue) ?></div>
      <div class="stat-sub">Direct guide booking earnings</div>
    </div>
    <div class="stat-icon-wrap amber">
      <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><line x1="12" y1="1" x2="12" y2="23"></line><path d="M17 5H9.5a3.5 3.5 0 0 0 0 7h5a3.5 3.5 0 0 1 0 7H6"></path></svg>
    </div>
  </div>
</div>

<!-- RECENT TRANSPORT BOOKINGS TABLE -->
<div class="admin-card">
  <div class="admin-card-header">
    <div>
      <h3>Recent Transport Bookings</h3>
      <p>Latest customer bookings across buses, trains, and flights</p>
    </div>
    <a href="bookings.php" class="btn btn-secondary btn-sm">View All Bookings &rarr;</a>
  </div>

  <div class="table-responsive">
    <table class="admin-table">
      <thead>
        <tr>
          <th>Ref ID</th>
          <th>Customer</th>
          <th>Type</th>
          <th>Route</th>
          <th>Travel Date</th>
          <th>Seats / Class</th>
          <th>Status</th>
        </tr>
      </thead>
      <tbody>
        <?php if (!empty($recent_transport)): ?>
          <?php foreach ($recent_transport as $tb): 
            $ref = 'WF-' . strtoupper(substr($tb['type'], 0, 2)) . '-' . str_pad($tb['id'], 6, '0', STR_PAD_LEFT);
            $typeClass = $tb['type'] === 'flight' ? 'badge-info' : ($tb['type'] === 'bus' ? 'badge-purple' : 'badge-warning');
          ?>
            <tr>
              <td><strong style="font-family:monospace; color:var(--accent);"><?= h($ref) ?></strong></td>
              <td>
                <strong><?= h($tb['user_name']) ?></strong><br>
                <span style="font-size:12px; color:var(--text-dim);"><?= h($tb['user_email']) ?></span>
              </td>
              <td><span class="badge <?= $typeClass ?>"><?= ucfirst(h($tb['type'])) ?></span></td>
              <td>
                <strong><?= h($tb['from_city']) ?> &rarr; <?= h($tb['to_city']) ?></strong><br>
                <span style="font-size:12px; color:var(--text-dim);"><?= h($tb['operator']) ?></span>
              </td>
              <td><?= $tb['travel_date'] ? date('M j, Y', strtotime($tb['travel_date'])) : 'Today / Any' ?></td>
              <td>
                <?= h($tb['seat_numbers'] ?: 'Standard') ?><br>
                <span style="font-size:11px; color:var(--text-dim);"><?= h($tb['travel_class']) ?></span>
              </td>
              <td><span class="badge badge-success">Confirmed</span></td>
            </tr>
          <?php endforeach; ?>
        <?php else: ?>
          <tr>
            <td colspan="7" style="text-align:center; padding:32px; color:var(--text-dim);">
              No transport bookings recorded yet.
            </td>
          </tr>
        <?php endif; ?>
      </tbody>
    </table>
  </div>
</div>

<!-- RECENT EVENT BOOKINGS & USERS GRID -->
<div class="form-grid-2">
  <!-- Recent Event Bookings -->
  <div class="admin-card">
    <div class="admin-card-header">
      <div>
        <h3>Recent Event Bookings</h3>
        <p>Latest tickets purchased for live shows</p>
      </div>
      <a href="bookings.php?type=event" class="btn btn-secondary btn-sm">View All &rarr;</a>
    </div>

    <div class="table-responsive">
      <table class="admin-table">
        <thead>
          <tr>
            <th>Code</th>
            <th>Customer</th>
            <th>Event / Tier</th>
            <th>Total</th>
          </tr>
        </thead>
        <tbody>
          <?php if (!empty($recent_events)): ?>
            <?php foreach ($recent_events as $eb): ?>
              <tr>
                <td><code style="color:var(--accent);"><?= h($eb['booking_code']) ?></code></td>
                <td>
                  <strong><?= h($eb['user_name']) ?></strong><br>
                  <span style="font-size:11.5px; color:var(--text-dim);"><?= h($eb['user_email']) ?></span>
                </td>
                <td>
                  <strong><?= h($eb['event_title']) ?></strong><br>
                  <span style="font-size:11.5px; color:var(--text-dim);"><?= h($eb['ticket_type']) ?> &bull; <?= (int)$eb['quantity'] ?> pax</span>
                </td>
                <td><strong>Rs <?= number_format($eb['total_price']) ?></strong></td>
              </tr>
            <?php endforeach; ?>
          <?php else: ?>
            <tr>
              <td colspan="4" style="text-align:center; padding:24px; color:var(--text-dim);">
                No event bookings recorded yet.
              </td>
            </tr>
          <?php endif; ?>
        </tbody>
      </table>
    </div>
  </div>

  <!-- Recent Users -->
  <div class="admin-card">
    <div class="admin-card-header">
      <div>
        <h3>Recently Registered Users</h3>
        <p>New customer accounts</p>
      </div>
      <a href="users.php" class="btn btn-secondary btn-sm">Manage Users &rarr;</a>
    </div>

    <div class="table-responsive">
      <table class="admin-table">
        <thead>
          <tr>
            <th>User</th>
            <th>Role</th>
            <th>Joined</th>
          </tr>
        </thead>
        <tbody>
          <?php if (!empty($recent_users)): ?>
            <?php foreach ($recent_users as $ru): ?>
              <tr>
                <td>
                  <strong><?= h($ru['name']) ?></strong><br>
                  <span style="font-size:12px; color:var(--text-dim);"><?= h($ru['email']) ?></span>
                </td>
                <td>
                  <span class="badge <?= $ru['role'] === 'admin' ? 'badge-purple' : 'badge-info' ?>">
                    <?= strtoupper(h($ru['role'])) ?>
                  </span>
                </td>
                <td><?= date('M j, Y', strtotime($ru['created_at'])) ?></td>
              </tr>
            <?php endforeach; ?>
          <?php else: ?>
            <tr>
              <td colspan="3" style="text-align:center; padding:24px; color:var(--text-dim);">
                No registered users found.
              </td>
            </tr>
          <?php endif; ?>
        </tbody>
      </table>
    </div>
  </div>
</div>

<?php include __DIR__ . '/includes/footer.php'; ?>
