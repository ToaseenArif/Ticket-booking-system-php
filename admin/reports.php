<?php
/**
 * admin/reports.php
 * Wayfare Business Intelligence & Operational Reports
 */

require_once __DIR__ . '/includes/auth.php';
require_admin();

$page_title = 'Reports &amp; Analytics';
$page_subtitle = 'Business intelligence, revenue distribution, popular routes, and customer trends';

// ── 1. CORE FINANCIAL & BOOKING TOTALS ──
$uCount = (int) $pdo->query("SELECT COUNT(*) FROM users WHERE role = 'user'")->fetchColumn();
$partnerCount = (int) $pdo->query("SELECT COUNT(*) FROM partners")->fetchColumn();
$newsletterCount = (int) $pdo->query("SELECT COUNT(*) FROM newsletter_subscribers")->fetchColumn();

// Transport breakdown
$tStats = $pdo->query("
    SELECT 
        COUNT(b.id) AS total_transport,
        SUM(CASE WHEN r.type = 'flight' THEN 1 ELSE 0 END) AS flight_cnt,
        SUM(CASE WHEN r.type = 'bus' THEN 1 ELSE 0 END) AS bus_cnt,
        SUM(CASE WHEN r.type = 'train' THEN 1 ELSE 0 END) AS train_cnt
    FROM bookings b
    JOIN routes r ON b.route_id = r.id
")->fetch() ?: ['total_transport' => 0, 'flight_cnt' => 0, 'bus_cnt' => 0, 'train_cnt' => 0];

$flight_cnt = (int)($tStats['flight_cnt'] ?? 0);
$bus_cnt    = (int)($tStats['bus_cnt'] ?? 0);
$train_cnt  = (int)($tStats['train_cnt'] ?? 0);
$transport_cnt = (int)($tStats['total_transport'] ?? 0);

// Transport Revenue breakdown by mode
$tRevStmt = $pdo->query("
    SELECT b.travel_class, b.seat_numbers, r.price, r.type
    FROM bookings b
    JOIN routes r ON b.route_id = r.id
");
$flight_rev = 0.0;
$bus_rev = 0.0;
$train_rev = 0.0;
while ($row = $tRevStmt->fetch()) {
    $basePrice = (float) $row['price'];
    $multiplier = 1.0;
    if ($row['travel_class'] === 'Business' && $row['type'] === 'flight') $multiplier = 1.85;
    elseif ($row['travel_class'] === 'Business' && $row['type'] === 'train') $multiplier = 1.45;
    elseif ($row['travel_class'] === 'AC Sleeper') $multiplier = 1.95;
    elseif ($row['travel_class'] === 'First Class') $multiplier = 2.4;

    $seats = !empty($row['seat_numbers']) ? count(explode(',', $row['seat_numbers'])) : 1;
    $fare = $basePrice * $multiplier * $seats;

    if ($row['type'] === 'flight') $flight_rev += $fare;
    elseif ($row['type'] === 'bus') $bus_rev += $fare;
    elseif ($row['type'] === 'train') $train_rev += $fare;
}
$transport_revenue = $flight_rev + $bus_rev + $train_rev;

// Event Stats
$eStats = $pdo->query("
    SELECT COUNT(*), COALESCE(SUM(quantity), 0), COALESCE(SUM(total_price), 0)
    FROM event_bookings
")->fetch(PDO::FETCH_NUM);
$event_booking_cnt = (int)($eStats[0] ?? 0);
$event_tickets_sold = (int)($eStats[1] ?? 0);
$event_revenue = (float)($eStats[2] ?? 0);

$grand_total_bookings = $transport_cnt + $event_booking_cnt;
$grand_total_revenue = $transport_revenue + $event_revenue;

// ── 2. MOST POPULAR TRAVEL ROUTES ──
$popularRoutesStmt = $pdo->query("
    SELECT r.id, r.type, r.from_city, r.to_city, r.operator, r.price,
           COUNT(b.id) AS booking_count
    FROM routes r
    LEFT JOIN bookings b ON r.id = b.route_id
    GROUP BY r.id
    ORDER BY booking_count DESC, r.price DESC
    LIMIT 6
");
$popular_routes = $popularRoutesStmt->fetchAll();

// ── 3. MOST POPULAR LIVE EVENTS ──
$popularEventsStmt = $pdo->query("
    SELECT e.id, e.title, e.category, e.city, e.venue, e.event_date,
           COALESCE(SUM(eb.quantity), 0) AS total_passes_sold,
           COALESCE(SUM(eb.total_price), 0) AS total_event_revenue
    FROM events e
    LEFT JOIN event_bookings eb ON e.id = eb.event_id
    GROUP BY e.id
    ORDER BY total_passes_sold DESC, total_event_revenue DESC
    LIMIT 5
");
$popular_events = $popularEventsStmt->fetchAll();

// ── 4. TOP CITY HUBS ──
$cityHubsStmt = $pdo->query("
    SELECT from_city AS city, COUNT(b.id) AS outbound_trips
    FROM routes r
    JOIN bookings b ON r.id = b.route_id
    GROUP BY from_city
    ORDER BY outbound_trips DESC
    LIMIT 5
");
$top_cities = $cityHubsStmt->fetchAll();

include __DIR__ . '/includes/header.php';
?>

<!-- SUMMARY FINANCIAL OVERVIEW -->
<div class="stats-grid">
  <div class="stat-card">
    <div class="stat-info">
      <h4>Gross System Revenue</h4>
      <div class="stat-value">Rs <?= number_format($grand_total_revenue) ?></div>
      <div class="stat-sub"><?= number_format($grand_total_bookings) ?> total confirmed orders</div>
    </div>
    <div class="stat-icon-wrap green">
      <svg width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><line x1="12" y1="1" x2="12" y2="23"></line><path d="M17 5H9.5a3.5 3.5 0 0 0 0 7h5a3.5 3.5 0 0 1 0 7H6"></path></svg>
    </div>
  </div>

  <div class="stat-card">
    <div class="stat-info">
      <h4>Transport Revenue</h4>
      <div class="stat-value">Rs <?= number_format($transport_revenue) ?></div>
      <div class="stat-sub">Across flight, rail &amp; bus services</div>
    </div>
    <div class="stat-icon-wrap blue">
      <svg width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M22 2L11 13"></path><path d="M22 2l-7 20-4-9-9-4 20-7z"></path></svg>
    </div>
  </div>

  <div class="stat-card">
    <div class="stat-info">
      <h4>Event Entertainment</h4>
      <div class="stat-value">Rs <?= number_format($event_revenue) ?></div>
      <div class="stat-sub"><?= $event_tickets_sold ?> passes issued</div>
    </div>
    <div class="stat-icon-wrap purple">
      <svg width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><rect x="3" y="4" width="18" height="18" rx="2"></rect><line x1="16" y1="2" x2="16" y2="6"></line></svg>
    </div>
  </div>

  <div class="stat-card">
    <div class="stat-info">
      <h4>Platform Reach</h4>
      <div class="stat-value"><?= number_format($uCount) ?> Users</div>
      <div class="stat-sub"><?= $partnerCount ?> Partners &bull; <?= $newsletterCount ?> Subscribers</div>
    </div>
    <div class="stat-icon-wrap amber">
      <svg width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M17 21v-2a4 4 0 0 0-4-4H5a4 4 0 0 0-4 4v2"></path><circle cx="9" cy="7" r="4"></circle><path d="M23 21v-2a4 4 0 0 0-3-3.87"></path></svg>
    </div>
  </div>
</div>

<!-- REVENUE & BOOKING SHARE GRAPHS / BREAKDOWN -->
<div class="form-grid-2">
  <!-- Revenue Distribution by Category -->
  <div class="admin-card">
    <div class="admin-card-header">
      <div>
        <h3>Revenue Distribution by Category</h3>
        <p>Breakdown of earnings across transport modes and events</p>
      </div>
    </div>

    <div class="admin-card-body">
      <?php
      $tot = max(1.0, $grand_total_revenue);
      $flight_pct = round(($flight_rev / $tot) * 100, 1);
      $bus_pct    = round(($bus_rev / $tot) * 100, 1);
      $train_pct  = round(($train_rev / $tot) * 100, 1);
      $event_pct  = round(($event_revenue / $tot) * 100, 1);
      ?>
      <div style="display:flex; flex-direction:column; gap:18px;">
        <div>
          <div style="display:flex; justify-content:space-between; font-size:13px; margin-bottom:6px;">
            <span><strong>Flight Fares</strong></span>
            <span>Rs <?= number_format($flight_rev) ?> (<?= $flight_pct ?>%)</span>
          </div>
          <div style="background:#1e293b; border-radius:999px; height:8px; overflow:hidden;">
            <div style="background:#38bdf8; width:<?= $flight_pct ?>%; height:100%;"></div>
          </div>
        </div>

        <div>
          <div style="display:flex; justify-content:space-between; font-size:13px; margin-bottom:6px;">
            <span><strong>Bus Tickets</strong></span>
            <span>Rs <?= number_format($bus_rev) ?> (<?= $bus_pct ?>%)</span>
          </div>
          <div style="background:#1e293b; border-radius:999px; height:8px; overflow:hidden;">
            <div style="background:#a78bfa; width:<?= $bus_pct ?>%; height:100%;"></div>
          </div>
        </div>

        <div>
          <div style="display:flex; justify-content:space-between; font-size:13px; margin-bottom:6px;">
            <span><strong>Train Bookings</strong></span>
            <span>Rs <?= number_format($train_rev) ?> (<?= $train_pct ?>%)</span>
          </div>
          <div style="background:#1e293b; border-radius:999px; height:8px; overflow:hidden;">
            <div style="background:#fbbf24; width:<?= $train_pct ?>%; height:100%;"></div>
          </div>
        </div>

        <div>
          <div style="display:flex; justify-content:space-between; font-size:13px; margin-bottom:6px;">
            <span><strong>Live Event Passes</strong></span>
            <span>Rs <?= number_format($event_revenue) ?> (<?= $event_pct ?>%)</span>
          </div>
          <div style="background:#1e293b; border-radius:999px; height:8px; overflow:hidden;">
            <div style="background:#fb7185; width:<?= $event_pct ?>%; height:100%;"></div>
          </div>
        </div>
      </div>
    </div>
  </div>

  <!-- Order Volume Distribution -->
  <div class="admin-card">
    <div class="admin-card-header">
      <div>
        <h3>Booking Volume by Mode</h3>
        <p>Share of total transactions</p>
      </div>
    </div>

    <div class="admin-card-body">
      <?php
      $bTot = max(1, $grand_total_bookings);
      $fl_o_pct = round(($flight_cnt / $bTot) * 100, 1);
      $bu_o_pct = round(($bus_cnt / $bTot) * 100, 1);
      $tr_o_pct = round(($train_cnt / $bTot) * 100, 1);
      $ev_o_pct = round(($event_booking_cnt / $bTot) * 100, 1);
      ?>
      <div style="display:flex; flex-direction:column; gap:18px;">
        <div>
          <div style="display:flex; justify-content:space-between; font-size:13px; margin-bottom:6px;">
            <span><strong>Flight Bookings</strong></span>
            <span><?= $flight_cnt ?> orders (<?= $fl_o_pct ?>%)</span>
          </div>
          <div style="background:#1e293b; border-radius:999px; height:8px; overflow:hidden;">
            <div style="background:#38bdf8; width:<?= $fl_o_pct ?>%; height:100%;"></div>
          </div>
        </div>

        <div>
          <div style="display:flex; justify-content:space-between; font-size:13px; margin-bottom:6px;">
            <span><strong>Bus Bookings</strong></span>
            <span><?= $bus_cnt ?> orders (<?= $bu_o_pct ?>%)</span>
          </div>
          <div style="background:#1e293b; border-radius:999px; height:8px; overflow:hidden;">
            <div style="background:#a78bfa; width:<?= $bu_o_pct ?>%; height:100%;"></div>
          </div>
        </div>

        <div>
          <div style="display:flex; justify-content:space-between; font-size:13px; margin-bottom:6px;">
            <span><strong>Train Bookings</strong></span>
            <span><?= $train_cnt ?> orders (<?= $tr_o_pct ?>%)</span>
          </div>
          <div style="background:#1e293b; border-radius:999px; height:8px; overflow:hidden;">
            <div style="background:#fbbf24; width:<?= $tr_o_pct ?>%; height:100%;"></div>
          </div>
        </div>

        <div>
          <div style="display:flex; justify-content:space-between; font-size:13px; margin-bottom:6px;">
            <span><strong>Event Pass Orders</strong></span>
            <span><?= $event_booking_cnt ?> orders (<?= $ev_o_pct ?>%)</span>
          </div>
          <div style="background:#1e293b; border-radius:999px; height:8px; overflow:hidden;">
            <div style="background:#fb7185; width:<?= $ev_o_pct ?>%; height:100%;"></div>
          </div>
        </div>
      </div>
    </div>
  </div>
</div>

<!-- POPULAR ROUTES & EVENTS -->
<div class="form-grid-2">
  <!-- Most Popular Routes -->
  <div class="admin-card">
    <div class="admin-card-header">
      <div>
        <h3>Top Travel Routes</h3>
        <p>Highest booked intercity connections</p>
      </div>
    </div>

    <div class="table-responsive">
      <table class="admin-table">
        <thead>
          <tr>
            <th>Type</th>
            <th>Route</th>
            <th>Operator</th>
            <th>Bookings</th>
          </tr>
        </thead>
        <tbody>
          <?php if (!empty($popular_routes)): ?>
            <?php foreach ($popular_routes as $pr): 
              $tBadge = match($pr['type']) {
                'flight' => 'badge-info',
                'bus'    => 'badge-purple',
                'train'  => 'badge-warning',
                default  => 'badge-info'
              };
            ?>
              <tr>
                <td><span class="badge <?= $tBadge ?>"><?= ucfirst(h($pr['type'])) ?></span></td>
                <td><strong><?= h($pr['from_city']) ?> &rarr; <?= h($pr['to_city']) ?></strong></td>
                <td><span style="font-size:12px; color:var(--admin-text-muted);"><?= h($pr['operator']) ?></span></td>
                <td><strong><?= (int)$pr['booking_count'] ?></strong></td>
              </tr>
            <?php endforeach; ?>
          <?php endif; ?>
        </tbody>
      </table>
    </div>
  </div>

  <!-- Top Events -->
  <div class="admin-card">
    <div class="admin-card-header">
      <div>
        <h3>Top Live Experiences</h3>
        <p>Events ranked by attendance &amp; ticket sales</p>
      </div>
    </div>

    <div class="table-responsive">
      <table class="admin-table">
        <thead>
          <tr>
            <th>Event Title</th>
            <th>Category</th>
            <th>Passes Sold</th>
            <th>Revenue</th>
          </tr>
        </thead>
        <tbody>
          <?php if (!empty($popular_events)): ?>
            <?php foreach ($popular_events as $pe): ?>
              <tr>
                <td>
                  <strong><?= h($pe['title']) ?></strong><br>
                  <span style="font-size:11.5px; color:var(--admin-text-dim);"><?= h($pe['city']) ?></span>
                </td>
                <td><span class="badge badge-purple"><?= h($pe['category']) ?></span></td>
                <td><strong><?= (int)$pe['total_passes_sold'] ?></strong></td>
                <td><strong style="color:#34d399;">Rs <?= number_format($pe['total_event_revenue']) ?></strong></td>
              </tr>
            <?php endforeach; ?>
          <?php endif; ?>
        </tbody>
      </table>
    </div>
  </div>
</div>

<?php include __DIR__ . '/includes/footer.php'; ?>
