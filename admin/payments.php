<?php
/**
 * admin/payments.php
 * Wayfare Payment & Transaction Ledger
 */

require_once __DIR__ . '/includes/auth.php';
require_admin();

$page_title = 'Payment Management';
$page_subtitle = 'Audit transaction records, settled ticket revenues, and customer receipt logs';

$search = trim($_GET['search'] ?? '');
$method_filter = trim($_GET['method'] ?? '');

// ── 1. Fetch Transport Payments ──
$tStmt = $pdo->query('
    SELECT b.id, b.travel_date, b.seat_numbers, b.travel_class, b.total_price, 
           b.payment_method, b.status, b.cancellation_fee, b.refund_amount, b.cancelled_at, b.booked_at,
           r.type, r.from_city, r.to_city, r.operator, r.price,
           u.id AS user_id, u.name AS user_name, u.email AS user_email
    FROM bookings b
    JOIN routes r ON b.route_id = r.id
    JOIN users u ON b.user_id = u.id
    ORDER BY b.booked_at DESC
');
$raw_t = $tStmt->fetchAll();

$transactions = [];
$gross_volume = 0.0;
$transport_vol = 0.0;
$event_vol = 0.0;
$total_refunds = 0.0;
$net_retained = 0.0;

foreach ($raw_t as $tb) {
    $amount = (float) $tb['total_price'];
    if ($amount <= 0) {
        $multiplier = 1.0;
        if ($tb['travel_class'] === 'Business' && $tb['type'] === 'flight') $multiplier = 1.85;
        elseif ($tb['travel_class'] === 'Business' && $tb['type'] === 'train') $multiplier = 1.45;
        elseif ($tb['travel_class'] === 'AC Sleeper') $multiplier = 1.95;
        elseif ($tb['travel_class'] === 'First Class') $multiplier = 2.4;
        $seats = !empty($tb['seat_numbers']) ? count(explode(',', $tb['seat_numbers'])) : 1;
        $amount = (float)$tb['price'] * $multiplier * $seats;
    }

    $ref = 'WF-' . strtoupper(substr($tb['type'], 0, 2)) . '-' . str_pad($tb['id'], 6, '0', STR_PAD_LEFT);
    $txn_id = 'TXN-TR-' . str_pad($tb['id'], 8, '0', STR_PAD_LEFT);
    $isCancelled = ($tb['status'] === 'cancelled');

    $gross_volume += $amount;
    $transport_vol += $amount;

    if ($isCancelled) {
        $fee = (float) $tb['cancellation_fee'] > 0 ? (float) $tb['cancellation_fee'] : round($amount * 0.30, 2);
        $refund = (float) $tb['refund_amount'] > 0 ? (float) $tb['refund_amount'] : round($amount * 0.70, 2);
        $total_refunds += $refund;
        $net_retained += $fee;
        $status_label = 'Cancelled (70% Refunded)';
        $status_badge = 'badge-danger';
    } else {
        $net_retained += $amount;
        $status_label = 'Paid & Settled';
        $status_badge = 'badge-success';
    }

    $transactions[] = [
        'id'             => $tb['id'],
        'txn_id'         => $txn_id,
        'booking_ref'    => $ref,
        'booking_type'   => ucfirst($tb['type']) . ' Booking',
        'item'           => $tb['from_city'] . ' → ' . $tb['to_city'] . ' (' . $tb['operator'] . ')',
        'customer_name'  => $tb['user_name'],
        'customer_email' => $tb['user_email'],
        'amount'         => $amount,
        'payment_method' => $tb['payment_method'] ?? 'Credit / Debit Card',
        'payment_status' => $status_label,
        'status_badge'   => $status_badge,
        'is_cancelled'   => $isCancelled,
        'date'           => $tb['booked_at'],
        'link'           => '../ticket.php?id=' . $tb['id'] . '&type=transport',
    ];
}

// ── 2. Fetch Event Payments ──
$eStmt = $pdo->query('
    SELECT eb.id, eb.quantity, eb.total_price, eb.payment_method, eb.status,
           eb.cancellation_fee, eb.refund_amount, eb.cancelled_at, eb.booking_code, eb.booked_at,
           e.title AS event_title, et.ticket_type,
           u.id AS user_id, u.name AS user_name, u.email AS user_email
    FROM event_bookings eb
    JOIN events e ON eb.event_id = e.id
    JOIN event_tickets et ON eb.ticket_id = et.id
    JOIN users u ON eb.user_id = u.id
    ORDER BY eb.booked_at DESC
');
$raw_e = $eStmt->fetchAll();

foreach ($raw_e as $eb) {
    $amount = (float)$eb['total_price'];
    $txn_id = 'TXN-EVT-' . strtoupper(substr(md5($eb['booking_code']), 0, 8));
    $isCancelled = ($eb['status'] === 'cancelled');

    $gross_volume += $amount;
    $event_vol += $amount;

    if ($isCancelled) {
        $fee = (float) $eb['cancellation_fee'] > 0 ? (float) $eb['cancellation_fee'] : round($amount * 0.30, 2);
        $refund = (float) $eb['refund_amount'] > 0 ? (float) $eb['refund_amount'] : round($amount * 0.70, 2);
        $total_refunds += $refund;
        $net_retained += $fee;
        $status_label = 'Cancelled (70% Refunded)';
        $status_badge = 'badge-danger';
    } else {
        $net_retained += $amount;
        $status_label = 'Paid & Settled';
        $status_badge = 'badge-success';
    }

    $transactions[] = [
        'id'             => $eb['id'],
        'txn_id'         => $txn_id,
        'booking_ref'    => $eb['booking_code'],
        'booking_type'   => 'Event Pass',
        'item'           => $eb['event_title'] . ' (' . $eb['ticket_type'] . ')',
        'customer_name'  => $eb['user_name'],
        'customer_email' => $eb['user_email'],
        'amount'         => $amount,
        'payment_method' => $eb['payment_method'] ?? 'Credit / Debit Card',
        'payment_status' => $status_label,
        'status_badge'   => $status_badge,
        'is_cancelled'   => $isCancelled,
        'date'           => $eb['booked_at'],
        'link'           => '../ticket.php?id=' . $eb['id'] . '&type=event',
    ];
}

// ── 3. Fetch Guide Payments ──
$gStmt = $pdo->query('
    SELECT gb.id, gb.guide_fee, gb.booking_date, gb.duration, gb.status, gb.created_at,
           g.name AS guide_name, g.city AS guide_city,
           u.id AS user_id, u.name AS user_name, u.email AS user_email
    FROM guide_bookings gb
    JOIN guides g ON gb.guide_id = g.id
    JOIN users u ON gb.user_id = u.id
    ORDER BY gb.created_at DESC
');
$raw_g = $gStmt->fetchAll();

foreach ($raw_g as $gb) {
    $amount = (float)$gb['guide_fee'];
    $txn_id = 'TXN-GD-' . str_pad($gb['id'], 8, '0', STR_PAD_LEFT);
    $ref = 'WF-GD-' . str_pad($gb['id'], 6, '0', STR_PAD_LEFT);

    $gross_volume += $amount;
    $net_retained += $amount;

    $transactions[] = [
        'id'             => $gb['id'],
        'txn_id'         => $txn_id,
        'booking_ref'    => $ref,
        'booking_type'   => 'Tour Guide',
        'item'           => 'Private Guide: ' . $gb['guide_name'] . ' (' . $gb['guide_city'] . ')',
        'customer_name'  => $gb['user_name'],
        'customer_email' => $gb['user_email'],
        'amount'         => $amount,
        'payment_method' => 'Card / Easypaisa',
        'payment_status' => 'Paid & Settled',
        'status_badge'   => 'badge-success',
        'is_cancelled'   => false,
        'date'           => $gb['created_at'],
        'link'           => 'guides.php?tab=bookings',
    ];
}

// Sort all transactions by date descending
usort($transactions, function ($a, $b) {
    return strtotime($b['date']) <=> strtotime($a['date']);
});

// Filter by search query if set
if ($search !== '') {
    $transactions = array_filter($transactions, function ($tx) use ($search) {
        return stripos($tx['customer_name'], $search) !== false ||
               stripos($tx['customer_email'], $search) !== false ||
               stripos($tx['booking_ref'], $search) !== false ||
               stripos($tx['txn_id'], $search) !== false ||
               stripos($tx['payment_method'], $search) !== false;
    });
}

// Analytics
$total_txns = count($transactions);
$avg_order_value = $total_txns > 0 ? $gross_volume / $total_txns : 0.0;

include __DIR__ . '/includes/header.php';
?>

<!-- METRICS OVERVIEW -->
<div class="stat-grid" style="grid-template-columns:repeat(auto-fit, minmax(220px, 1fr));">
  <div class="stat-card">
    <div class="stat-info">
      <h4>Net Retained Revenue</h4>
      <div class="stat-value" style="color:var(--admin-accent);">Rs <?= number_format($net_retained) ?></div>
      <div class="stat-sub">After 70% customer refunds</div>
    </div>
    <div class="stat-icon-wrap emerald">
      <svg width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><rect x="1" y="4" width="22" height="16" rx="2" ry="2"></rect><line x1="1" y1="10" x2="23" y2="10"></line></svg>
    </div>
  </div>

  <div class="stat-card">
    <div class="stat-info">
      <h4>Gross Booked Volume</h4>
      <div class="stat-value">Rs <?= number_format($gross_volume) ?></div>
      <div class="stat-sub">Total sales volume</div>
    </div>
    <div class="stat-icon-wrap blue">
      <svg width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M22 2L11 13"></path><path d="M22 2l-7 20-4-9-9-4 20-7z"></path></svg>
    </div>
  </div>

  <div class="stat-card">
    <div class="stat-info">
      <h4>Total Refunds Issued</h4>
      <div class="stat-value" style="color:#f87171;">Rs <?= number_format($total_refunds) ?></div>
      <div class="stat-sub">70% refunds returned</div>
    </div>
    <div class="stat-icon-wrap rose">
      <svg width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M3 10h10a8 8 0 018 8v2M3 10l6 6m-6-6l6-6"/></svg>
    </div>
  </div>

  <div class="stat-card">
    <div class="stat-info">
      <h4>Avg Order Value</h4>
      <div class="stat-value">Rs <?= number_format($avg_order_value) ?></div>
      <div class="stat-sub">Across <?= $total_txns ?> orders</div>
    </div>
    <div class="stat-icon-wrap amber">
      <svg width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><line x1="12" y1="1" x2="12" y2="23"></line><path d="M17 5H9.5a3.5 3.5 0 0 0 0 7h5a3.5 3.5 0 0 1 0 7H6"></path></svg>
    </div>
  </div>
</div>

<!-- PAYMENTS TABLE -->
<div class="admin-card">
  <div class="admin-card-header">
    <div>
      <h3>Transaction Ledger (<?= count($transactions) ?>)</h3>
      <p>Complete record of settled customer checkouts and payments</p>
    </div>

    <div class="admin-search-bar">
      <form method="get" action="payments.php" style="display:flex; gap:10px;">
        <input type="text" name="search" class="admin-input" placeholder="Search customer, Txn ID, or Ref..." value="<?= h($search) ?>">
        <button type="submit" class="admin-btn admin-btn-secondary">Search</button>
        <?php if ($search !== ''): ?>
          <a href="payments.php" class="admin-btn admin-btn-secondary">Reset</a>
        <?php endif; ?>
      </form>
    </div>
  </div>

  <div class="table-responsive">
    <table class="admin-table">
      <thead>
        <tr>
          <th>Transaction ID</th>
          <th>Booking Ref</th>
          <th>Customer</th>
          <th>Purchased Service</th>
          <th>Amount Paid</th>
          <th>Payment Method</th>
          <th>Status</th>
          <th>Timestamp</th>
          <th style="text-align:right;">Receipt</th>
        </tr>
      </thead>
      <tbody>
        <?php if (!empty($transactions)): ?>
          <?php foreach ($transactions as $tx): ?>
            <tr>
              <td><strong style="font-family:monospace; color:var(--admin-accent); font-size:12.5px;"><?= h($tx['txn_id']) ?></strong></td>
              <td><code><?= h($tx['booking_ref']) ?></code></td>
              <td>
                <strong><?= h($tx['customer_name']) ?></strong><br>
                <span style="font-size:11.5px; color:var(--admin-text-muted);"><?= h($tx['customer_email']) ?></span>
              </td>
              <td>
                <span class="badge badge-purple" style="font-size:10px; margin-bottom:2px;"><?= h($tx['booking_type']) ?></span><br>
                <span style="font-size:12px; color:var(--admin-text-muted);"><?= h($tx['item']) ?></span>
              </td>
              <td><strong style="color:#34d399; font-size:14px;">Rs <?= number_format($tx['amount']) ?></strong></td>
              <td>
                <span style="font-size:12px; color:var(--admin-text);"><?= h($tx['payment_method']) ?></span>
              </td>
              <td><span class="badge <?= h($tx['status_badge']) ?>"><?= h($tx['payment_status']) ?></span></td>
              <td><?= date('M j, Y - g:i A', strtotime($tx['date'])) ?></td>
              <td style="text-align:right;">
                <a href="<?= h($tx['link']) ?>" target="_blank" class="admin-btn admin-btn-secondary admin-btn-sm">View Receipt</a>
              </td>
            </tr>
          <?php endforeach; ?>
        <?php else: ?>
          <tr>
            <td colspan="9" style="text-align:center; padding:36px; color:var(--admin-text-muted);">
              No transaction records found matching your query.
            </td>
          </tr>
        <?php endif; ?>
      </tbody>
    </table>
  </div>
</div>

<?php include __DIR__ . '/includes/footer.php'; ?>
