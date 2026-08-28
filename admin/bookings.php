<?php
/**
 * admin/bookings.php
 * Wayfare Master Booking Management
 */

require_once __DIR__ . '/includes/auth.php';
require_admin();

$page_title = 'Booking Management';
$page_subtitle = 'Track, inspect, and manage transport bookings and digital event passes';

$message = '';
$error = '';

// ── Handle Booking Cancellation ──
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $csrf = $_POST['csrf_token'] ?? '';
    if (!verify_admin_csrf($csrf)) {
        $error = 'Security check failed. Please refresh and try again.';
    } else {
        $post_action = $_POST['form_action'] ?? '';

        // 1. CANCEL TRANSPORT BOOKING
        if ($post_action === 'cancel_transport_booking') {
            $bid = (int) ($_POST['booking_id'] ?? 0);
            $bStmt = $pdo->prepare(
                'SELECT b.*, r.price AS base_price, r.type AS route_type 
                 FROM bookings b 
                 JOIN routes r ON b.route_id = r.id 
                 WHERE b.id = :id'
            );
            $bStmt->execute(['id' => $bid]);
            $tb = $bStmt->fetch();

            if ($tb) {
                $total = (float) $tb['total_price'];
                if ($total <= 0) {
                    $multiplier = 1.0;
                    if ($tb['travel_class'] === 'Business' && $tb['route_type'] === 'flight') $multiplier = 1.85;
                    elseif ($tb['travel_class'] === 'Business' && $tb['route_type'] === 'train') $multiplier = 1.45;
                    elseif ($tb['travel_class'] === 'AC Sleeper') $multiplier = 1.95;
                    elseif ($tb['travel_class'] === 'First Class') $multiplier = 2.4;
                    $seatCount = !empty($tb['seat_numbers']) ? count(explode(',', $tb['seat_numbers'])) : 1;
                    $total = round($tb['base_price'] * $multiplier * $seatCount, 2);
                }

                $cancellation_fee = round($total * 0.30, 2); // 30% fee
                $refund_amount    = round($total * 0.70, 2); // 70% refund

                $upd = $pdo->prepare(
                    'UPDATE bookings 
                     SET status = "cancelled", 
                         total_price = :tot,
                         cancellation_fee = :fee, 
                         refund_amount = :refund, 
                         cancelled_at = NOW() 
                     WHERE id = :id'
                );
                $upd->execute([
                    'tot'    => $total,
                    'fee'    => $cancellation_fee,
                    'refund' => $refund_amount,
                    'id'     => $bid,
                ]);

                $message = 'Transport booking #' . $bid . ' has been cancelled. (30% fee: Rs ' . number_format($cancellation_fee) . ' retained, 70% refund: Rs ' . number_format($refund_amount) . ' recorded).';
            }
        }

        // 2. CANCEL EVENT BOOKING
        if ($post_action === 'cancel_event_booking') {
            $eb_id = (int) ($_POST['event_booking_id'] ?? 0);
            try {
                $pdo->beginTransaction();
                $ebStmt = $pdo->prepare('SELECT * FROM event_bookings WHERE id = :id FOR UPDATE');
                $ebStmt->execute(['id' => $eb_id]);
                $eb = $ebStmt->fetch();

                if ($eb) {
                    $total = (float) $eb['total_price'];
                    $cancellation_fee = round($total * 0.30, 2);
                    $refund_amount    = round($total * 0.70, 2);

                    // Restore ticket capacity
                    $rst = $pdo->prepare('UPDATE event_tickets SET available_quantity = available_quantity + :qty WHERE id = :tid');
                    $rst->execute(['qty' => $eb['quantity'], 'tid' => $eb['ticket_id']]);

                    $upd = $pdo->prepare(
                        'UPDATE event_bookings 
                         SET status = "cancelled", 
                             cancellation_fee = :fee, 
                             refund_amount = :refund, 
                             cancelled_at = NOW() 
                         WHERE id = :id'
                    );
                    $upd->execute([
                        'fee'    => $cancellation_fee,
                        'refund' => $refund_amount,
                        'id'     => $eb_id,
                    ]);

                    $pdo->commit();
                    $message = 'Event booking #' . $eb['booking_code'] . ' has been cancelled, ticket inventory restored (30% fee: Rs ' . number_format($cancellation_fee) . ', 70% refund: Rs ' . number_format($refund_amount) . ').';
                } else {
                    $pdo->rollBack();
                }
            } catch (Exception $e) {
                if ($pdo->inTransaction()) $pdo->rollBack();
                $error = 'Error cancelling event booking: ' . $e->getMessage();
            }
        }
    }
}

// ── Filter Parameters ──
$active_tab = $_GET['tab'] ?? 'all';
$search_query = trim($_GET['search'] ?? '');

// ── 1. Fetch Transport Bookings ──
$tSql = '
    SELECT b.id, b.travel_date, b.passengers, b.seat_numbers, b.travel_class, 
           b.total_price, b.payment_method, b.status, b.cancellation_fee, b.refund_amount, b.cancelled_at, b.booked_at,
           r.type, r.from_city, r.to_city, r.operator, r.price, r.duration, r.departs,
           u.id AS user_id, u.name AS user_name, u.email AS user_email
    FROM bookings b
    JOIN routes r ON b.route_id = r.id
    JOIN users u ON b.user_id = u.id
    WHERE 1=1
';
$tParams = [];

if ($active_tab === 'flight' || $active_tab === 'bus' || $active_tab === 'train') {
    $tSql .= ' AND r.type = :tab_type';
    $tParams['tab_type'] = $active_tab;
}

if ($search_query !== '') {
    $tSql .= ' AND (u.name LIKE :q1 OR u.email LIKE :q2 OR r.operator LIKE :q3 OR r.from_city LIKE :q4 OR r.to_city LIKE :q5)';
    $qTerm = '%' . $search_query . '%';
    $tParams['q1'] = $qTerm;
    $tParams['q2'] = $qTerm;
    $tParams['q3'] = $qTerm;
    $tParams['q4'] = $qTerm;
    $tParams['q5'] = $qTerm;
}

$tSql .= ' ORDER BY b.booked_at DESC';
$tStmt = $pdo->prepare($tSql);
$tStmt->execute($tParams);
$raw_transport_bookings = $tStmt->fetchAll();

// Calculate total fare for each transport booking
$transport_bookings = [];
foreach ($raw_transport_bookings as $b) {
    $multiplier = 1.0;
    if ($b['travel_class'] === 'Business' && $b['type'] === 'flight') $multiplier = 1.85;
    elseif ($b['travel_class'] === 'Business' && $b['type'] === 'train') $multiplier = 1.45;
    elseif ($b['travel_class'] === 'AC Sleeper') $multiplier = 1.95;
    elseif ($b['travel_class'] === 'First Class') $multiplier = 2.4;

    $seats = !empty($b['seat_numbers']) ? count(explode(',', $b['seat_numbers'])) : 1;
    $b['calculated_fare'] = (float)$b['price'] * $multiplier * $seats;
    $b['ref_code'] = 'WF-' . strtoupper(substr($b['type'], 0, 2)) . '-' . str_pad($b['id'], 6, '0', STR_PAD_LEFT);
    $transport_bookings[] = $b;
}

// ── 2. Fetch Event Bookings ──
$eSql = '
    SELECT eb.id, eb.quantity, eb.total_price, eb.booking_code, eb.booked_at,
           e.title AS event_title, e.venue, e.city, e.event_date, e.event_time, e.category,
           et.ticket_type, et.price AS unit_price,
           u.id AS user_id, u.name AS user_name, u.email AS user_email
    FROM event_bookings eb
    JOIN events e ON eb.event_id = e.id
    JOIN event_tickets et ON eb.ticket_id = et.id
    JOIN users u ON eb.user_id = u.id
    WHERE 1=1
';
$eParams = [];

if ($search_query !== '') {
    $eSql .= ' AND (u.name LIKE :eq1 OR u.email LIKE :eq2 OR e.title LIKE :eq3 OR eb.booking_code LIKE :eq4)';
    $eqTerm = '%' . $search_query . '%';
    $eParams['eq1'] = $eqTerm;
    $eParams['eq2'] = $eqTerm;
    $eParams['eq3'] = $eqTerm;
    $eParams['eq4'] = $eqTerm;
}

$eSql .= ' ORDER BY eb.booked_at DESC';
$eStmt = $pdo->prepare($eSql);
$eStmt->execute($eParams);
$event_bookings = $eStmt->fetchAll();

// Counts for tabs
$all_transport_count = count($transport_bookings);
$event_count = count($event_bookings);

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

<!-- NAVIGATION TABS & SEARCH -->
<div class="admin-card" style="margin-bottom: 20px;">
  <div class="admin-card-header" style="border-bottom:none;">
    <div style="display:flex; gap:8px; flex-wrap:wrap;">
      <a href="bookings.php?tab=all<?= $search_query ? '&search=' . urlencode($search_query) : '' ?>" class="admin-btn <?= $active_tab === 'all' ? 'admin-btn-primary' : 'admin-btn-secondary' ?> admin-btn-sm">
        All Bookings
      </a>
      <a href="bookings.php?tab=flight<?= $search_query ? '&search=' . urlencode($search_query) : '' ?>" class="admin-btn <?= $active_tab === 'flight' ? 'admin-btn-primary' : 'admin-btn-secondary' ?> admin-btn-sm">
        Flights
      </a>
      <a href="bookings.php?tab=bus<?= $search_query ? '&search=' . urlencode($search_query) : '' ?>" class="admin-btn <?= $active_tab === 'bus' ? 'admin-btn-primary' : 'admin-btn-secondary' ?> admin-btn-sm">
        Buses
      </a>
      <a href="bookings.php?tab=train<?= $search_query ? '&search=' . urlencode($search_query) : '' ?>" class="admin-btn <?= $active_tab === 'train' ? 'admin-btn-primary' : 'admin-btn-secondary' ?> admin-btn-sm">
        Trains
      </a>
      <a href="bookings.php?tab=events<?= $search_query ? '&search=' . urlencode($search_query) : '' ?>" class="admin-btn <?= $active_tab === 'events' ? 'admin-btn-primary' : 'admin-btn-secondary' ?> admin-btn-sm">
        Event Passes
      </a>
    </div>

    <form method="get" action="bookings.php" style="display:flex; gap:10px;">
      <input type="hidden" name="tab" value="<?= h($active_tab) ?>">
      <input type="text" name="search" class="admin-input" placeholder="Search customer, ref, or trip..." value="<?= h($search_query) ?>">
      <button type="submit" class="admin-btn admin-btn-secondary">Search</button>
      <?php if ($search_query !== ''): ?>
        <a href="bookings.php?tab=<?= h($active_tab) ?>" class="admin-btn admin-btn-secondary">Reset</a>
      <?php endif; ?>
    </form>
  </div>
</div>

<?php if ($active_tab !== 'events'): ?>
  <!-- TRANSPORT BOOKINGS TABLE -->
  <div class="admin-card">
    <div class="admin-card-header">
      <div>
        <h3>Transport Bookings (<?= count($transport_bookings) ?>)</h3>
        <p>Reservations for flight, bus, and rail services</p>
      </div>
    </div>

    <div class="table-responsive">
      <table class="admin-table">
        <thead>
          <tr>
            <th>Booking Ref</th>
            <th>Customer</th>
            <th>Type</th>
            <th>Route Details</th>
            <th>Travel Date</th>
            <th>Seats / Class</th>
            <th>Payment &amp; Amount</th>
            <th>Status</th>
            <th>Booked At</th>
            <th style="text-align:right;">Action</th>
          </tr>
        </thead>
        <tbody>
          <?php if (!empty($transport_bookings)): ?>
            <?php foreach ($transport_bookings as $tb): 
              $isCancelled = ($tb['status'] === 'cancelled');
              $typeBadge = match($tb['type']) {
                'flight' => 'badge-info',
                'bus'    => 'badge-purple',
                'train'  => 'badge-warning',
                default  => 'badge-info'
              };
              $fare = (float) $tb['calculated_fare'];
              $fee30 = round($fare * 0.30, 2);
              $ref70 = round($fare * 0.70, 2);
            ?>
              <tr style="<?= $isCancelled ? 'opacity:0.8; background:rgba(239, 68, 68, 0.05);' : '' ?>">
                <td><strong style="font-family:monospace; color:var(--admin-accent);"><?= h($tb['ref_code']) ?></strong></td>
                <td>
                  <strong><?= h($tb['user_name']) ?></strong><br>
                  <span style="font-size:11.5px; color:var(--admin-text-muted);"><?= h($tb['user_email']) ?></span>
                </td>
                <td><span class="badge <?= $typeBadge ?>"><?= ucfirst(h($tb['type'])) ?></span></td>
                <td>
                  <strong><?= h($tb['from_city']) ?> &rarr; <?= h($tb['to_city']) ?></strong><br>
                  <span style="font-size:11.5px; color:var(--admin-text-dim);"><?= h($tb['operator']) ?></span>
                </td>
                <td><?= $tb['travel_date'] ? date('M j, Y', strtotime($tb['travel_date'])) : 'Flexible / Today' ?></td>
                <td>
                  <strong><?= h($tb['seat_numbers'] ?: 'Standard') ?></strong><br>
                  <span style="font-size:11px; color:var(--admin-text-muted);"><?= h($tb['travel_class']) ?></span>
                </td>
                <td>
                  <strong style="color:#34d399;">Rs <?= number_format($fare) ?></strong><br>
                  <span style="font-size:11px; color:var(--admin-text-muted);"><?= h($tb['payment_method'] ?? 'Card') ?></span>
                </td>
                <td>
                  <?php if ($isCancelled): ?>
                    <span class="badge badge-danger" title="Fee: Rs <?= number_format($tb['cancellation_fee'] > 0 ? $tb['cancellation_fee'] : $fee30) ?>, Refund: Rs <?= number_format($tb['refund_amount'] > 0 ? $tb['refund_amount'] : $ref70) ?>">
                      Cancelled &bull; 70% Refunded
                    </span>
                  <?php else: ?>
                    <span class="badge badge-success">Confirmed</span>
                  <?php endif; ?>
                </td>
                <td><?= date('M j, Y g:i A', strtotime($tb['booked_at'])) ?></td>
                <td style="text-align:right; white-space:nowrap;">
                  <a href="../ticket.php?id=<?= (int)$tb['id'] ?>&type=transport" target="_blank" class="admin-btn admin-btn-secondary admin-btn-sm" title="View E-Ticket">E-Ticket</a>
                  <?php if (!$isCancelled): ?>
                    <form method="post" action="bookings.php?tab=<?= h($active_tab) ?>" style="display:inline-block;" onsubmit="return confirm('Cancel this booking?\n\n- 30% Fee Deducted: Rs <?= number_format($fee30) ?>\n- 70% Refund to User: Rs <?= number_format($ref70) ?>\n\nProceed?')">
                      <input type="hidden" name="csrf_token" value="<?= admin_csrf_token() ?>">
                      <input type="hidden" name="form_action" value="cancel_transport_booking">
                      <input type="hidden" name="booking_id" value="<?= (int)$tb['id'] ?>">
                      <button type="submit" class="admin-btn admin-btn-danger admin-btn-sm">Cancel (70% Ref)</button>
                    </form>
                  <?php else: ?>
                    <span style="font-size:11px; color:#ef4444; font-weight:600;">Refund Issued</span>
                  <?php endif; ?>
                </td>
              </tr>
            <?php endforeach; ?>
          <?php else: ?>
            <tr>
              <td colspan="10" style="text-align:center; padding:36px; color:var(--admin-text-muted);">
                No transport bookings found matching your filter criteria.
              </td>
            </tr>
          <?php endif; ?>
        </tbody>
      </table>
    </div>
  </div>
<?php endif; ?>

<?php if ($active_tab === 'all' || $active_tab === 'events'): ?>
  <!-- EVENT PASSES TABLE -->
  <div class="admin-card">
    <div class="admin-card-header">
      <div>
        <h3>Event Passes (<?= count($event_bookings) ?>)</h3>
        <p>Passes issued for live events and concerts</p>
      </div>
    </div>

    <div class="table-responsive">
      <table class="admin-table">
        <thead>
          <tr>
            <th>Pass Code</th>
            <th>Customer</th>
            <th>Event Title</th>
            <th>Venue &amp; City</th>
            <th>Event Date</th>
            <th>Tier &amp; Quantity</th>
            <th>Payment &amp; Total</th>
            <th>Status</th>
            <th>Purchased At</th>
            <th style="text-align:right;">Action</th>
          </tr>
        </thead>
        <tbody>
          <?php if (!empty($event_bookings)): ?>
            <?php foreach ($event_bookings as $eb): 
              $isCancelled = ($eb['status'] === 'cancelled');
              $price = (float) $eb['total_price'];
              $fee30 = round($price * 0.30, 2);
              $ref70 = round($price * 0.70, 2);
            ?>
              <tr style="<?= $isCancelled ? 'opacity:0.8; background:rgba(239, 68, 68, 0.05);' : '' ?>">
                <td><strong style="font-family:monospace; color:var(--admin-accent);"><?= h($eb['booking_code']) ?></strong></td>
                <td>
                  <strong><?= h($eb['user_name']) ?></strong><br>
                  <span style="font-size:11.5px; color:var(--admin-text-muted);"><?= h($eb['user_email']) ?></span>
                </td>
                <td>
                  <strong><?= h($eb['event_title']) ?></strong><br>
                  <span class="badge badge-purple" style="font-size:10px;"><?= h($eb['category']) ?></span>
                </td>
                <td><?= h($eb['venue']) ?>, <?= h($eb['city']) ?></td>
                <td>
                  <?= date('M j, Y', strtotime($eb['event_date'])) ?><br>
                  <span style="font-size:11.5px; color:var(--admin-text-dim);"><?= h($eb['event_time']) ?></span>
                </td>
                <td>
                  <strong><?= h($eb['ticket_type']) ?></strong><br>
                  <span style="font-size:11.5px; color:var(--admin-text-muted);"><?= (int)$eb['quantity'] ?> Pass<?= $eb['quantity'] > 1 ? 'es' : '' ?></span>
                </td>
                <td>
                  <strong style="color:#34d399;">Rs <?= number_format($price) ?></strong><br>
                  <span style="font-size:11px; color:var(--admin-text-muted);"><?= h($eb['payment_method'] ?? 'Card') ?></span>
                </td>
                <td>
                  <?php if ($isCancelled): ?>
                    <span class="badge badge-danger" title="Fee: Rs <?= number_format($eb['cancellation_fee'] > 0 ? $eb['cancellation_fee'] : $fee30) ?>, Refund: Rs <?= number_format($eb['refund_amount'] > 0 ? $eb['refund_amount'] : $ref70) ?>">
                      Cancelled &bull; 70% Refunded
                    </span>
                  <?php else: ?>
                    <span class="badge badge-success">Confirmed</span>
                  <?php endif; ?>
                </td>
                <td><?= date('M j, Y g:i A', strtotime($eb['booked_at'])) ?></td>
                <td style="text-align:right; white-space:nowrap;">
                  <a href="../ticket.php?id=<?= (int)$eb['id'] ?>&type=event" target="_blank" class="admin-btn admin-btn-secondary admin-btn-sm" title="View Digital Pass">E-Pass</a>
                  <?php if (!$isCancelled): ?>
                    <form method="post" action="bookings.php?tab=<?= h($active_tab) ?>" style="display:inline-block;" onsubmit="return confirm('Cancel this event pass?\n\n- Restores ticket inventory\n- 30% Fee Deducted: Rs <?= number_format($fee30) ?>\n- 70% Refund to User: Rs <?= number_format($ref70) ?>\n\nProceed?')">
                      <input type="hidden" name="csrf_token" value="<?= admin_csrf_token() ?>">
                      <input type="hidden" name="form_action" value="cancel_event_booking">
                      <input type="hidden" name="event_booking_id" value="<?= (int)$eb['id'] ?>">
                      <button type="submit" class="admin-btn admin-btn-danger admin-btn-sm">Cancel (70% Ref)</button>
                    </form>
                  <?php else: ?>
                    <span style="font-size:11px; color:#ef4444; font-weight:600;">Refund Issued</span>
                  <?php endif; ?>
                </td>
              </tr>
            <?php endforeach; ?>
          <?php else: ?>
            <tr>
              <td colspan="10" style="text-align:center; padding:36px; color:var(--admin-text-muted);">
                No event bookings found.
              </td>
            </tr>
          <?php endif; ?>
        </tbody>
      </table>
    </div>
  </div>
<?php endif; ?>

<?php include __DIR__ . '/includes/footer.php'; ?>

