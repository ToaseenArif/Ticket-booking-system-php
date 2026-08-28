<?php
require_once __DIR__ . '/config.php';

// Must be logged in to see bookings
if (!is_logged_in()) {
    $_SESSION['redirect_after_login'] = 'my_bookings.php';
    header('Location: signin.php');
    exit;
}

$cancel_message = '';
$cancel_error   = '';
$active_tab     = $_GET['tab'] ?? 'transport';

// Handle transport booking cancellation
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['cancel_booking_id'])) {
    $booking_id = (int) $_POST['cancel_booking_id'];
    
    // Fetch booking details
    $bStmt = $pdo->prepare(
        'SELECT b.*, r.price AS base_price, r.type AS route_type 
         FROM bookings b 
         JOIN routes r ON b.route_id = r.id 
         WHERE b.id = :id AND b.user_id = :uid'
    );
    $bStmt->execute(['id' => $booking_id, 'uid' => $_SESSION['user_id']]);
    $booking = $bStmt->fetch();

    if ($booking) {
        if ($booking['status'] === 'cancelled') {
            $cancel_error = 'This booking has already been cancelled.';
        } else {
            $total = (float) $booking['total_price'];
            if ($total <= 0) {
                $multiplier = 1.0;
                if ($booking['travel_class'] === 'Business' && $booking['route_type'] === 'flight') $multiplier = 1.85;
                elseif ($booking['travel_class'] === 'Business' && $booking['route_type'] === 'train') $multiplier = 1.45;
                elseif ($booking['travel_class'] === 'AC Sleeper') $multiplier = 1.95;
                elseif ($booking['travel_class'] === 'First Class') $multiplier = 2.4;
                $seatCount = !empty($booking['seat_numbers']) ? count(explode(',', $booking['seat_numbers'])) : 1;
                $total = round($booking['base_price'] * $multiplier * $seatCount, 2);
            }

            $cancellation_fee = round($total * 0.30, 2); // 30% deduction fee
            $refund_amount    = round($total * 0.70, 2); // 70% refund returned to customer

            $upd = $pdo->prepare(
                'UPDATE bookings 
                 SET status = "cancelled", 
                     total_price = :tot,
                     cancellation_fee = :fee, 
                     refund_amount = :refund, 
                     cancelled_at = NOW() 
                 WHERE id = :id AND user_id = :uid'
            );
            $upd->execute([
                'tot'    => $total,
                'fee'    => $cancellation_fee,
                'refund' => $refund_amount,
                'id'     => $booking_id,
                'uid'    => $_SESSION['user_id'],
            ]);

            $cancel_message = 'Transport booking #' . $booking_id . ' has been cancelled. As per Wayfare policy, a 30% cancellation fee (Rs ' . number_format($cancellation_fee) . ') was deducted, and a 70% refund of Rs ' . number_format($refund_amount) . ' has been processed back to your ' . h($booking['payment_method']) . '.';
        }
    }
}

// Handle event booking cancellation
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['cancel_event_booking_id'])) {
    $eb_id = (int) $_POST['cancel_event_booking_id'];

    $pdo->beginTransaction();
    try {
        $ebStmt = $pdo->prepare(
            'SELECT * FROM event_bookings WHERE id = :id AND user_id = :uid FOR UPDATE'
        );
        $ebStmt->execute(['id' => $eb_id, 'uid' => $_SESSION['user_id']]);
        $eb = $ebStmt->fetch();

        if ($eb) {
            if ($eb['status'] === 'cancelled') {
                $cancel_error = 'This event pass has already been cancelled.';
                $pdo->rollBack();
            } else {
                $total = (float) $eb['total_price'];
                $cancellation_fee = round($total * 0.30, 2); // 30% fee
                $refund_amount    = round($total * 0.70, 2); // 70% refund

                // Restore inventory
                $restore = $pdo->prepare(
                    'UPDATE event_tickets SET available_quantity = available_quantity + :qty WHERE id = :tid'
                );
                $restore->execute(['qty' => $eb['quantity'], 'tid' => $eb['ticket_id']]);

                // Update event booking status
                $upd = $pdo->prepare(
                    'UPDATE event_bookings 
                     SET status = "cancelled", 
                         cancellation_fee = :fee, 
                         refund_amount = :refund, 
                         cancelled_at = NOW() 
                     WHERE id = :id AND user_id = :uid'
                );
                $upd->execute([
                    'fee'    => $cancellation_fee,
                    'refund' => $refund_amount,
                    'id'     => $eb_id,
                    'uid'    => $_SESSION['user_id'],
                ]);

                $pdo->commit();
                $cancel_message = 'Event pass booking #' . $eb['booking_code'] . ' has been cancelled and tickets restored to inventory. 30% fee (Rs ' . number_format($cancellation_fee) . ') was deducted, and 70% refund of Rs ' . number_format($refund_amount) . ' has been initiated to your ' . h($eb['payment_method']) . '.';
                $active_tab = 'events';
            }
        } else {
            $pdo->rollBack();
        }
    } catch (Exception $e) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        $cancel_error = 'Error processing cancellation: ' . $e->getMessage();
    }
}

// Fetch transport bookings (only active bookings OR cancelled bookings viewed less than 2 times)
$stmt = $pdo->prepare(
    'SELECT b.id AS booking_id, b.travel_date, b.passengers, b.seat_numbers, b.travel_class, 
            b.total_price, b.payment_method, b.status, b.cancellation_fee, b.refund_amount, 
            b.cancelled_at, b.cancelled_view_count, b.booked_at,
            r.type, r.from_city, r.to_city, r.operator, r.price AS base_price, r.duration, r.departs
     FROM bookings b
     INNER JOIN routes r ON b.route_id = r.id
     WHERE b.user_id = :uid 
       AND (b.status = "confirmed" OR (b.status = "cancelled" AND b.cancelled_view_count < 2))
     ORDER BY b.booked_at DESC'
);
$stmt->execute(['uid' => $_SESSION['user_id']]);
$transportBookings = $stmt->fetchAll();

// Fetch event bookings (only active bookings OR cancelled bookings viewed less than 2 times)
$eStmt = $pdo->prepare(
    'SELECT eb.id AS event_booking_id, eb.quantity, eb.total_price, eb.payment_method, eb.status,
            eb.cancellation_fee, eb.refund_amount, eb.cancelled_at, eb.cancelled_view_count, eb.booking_code, eb.booked_at,
            e.title AS event_title, e.venue, e.city, e.event_date, e.event_time, e.category, e.image,
            et.ticket_type, et.price AS unit_price
     FROM event_bookings eb
     INNER JOIN events e ON eb.event_id = e.id
     INNER JOIN event_tickets et ON eb.ticket_id = et.id
     WHERE eb.user_id = :uid 
       AND (eb.status = "confirmed" OR (eb.status = "cancelled" AND eb.cancelled_view_count < 2))
     ORDER BY eb.booked_at DESC'
);
$eStmt->execute(['uid' => $_SESSION['user_id']]);
$eventBookings = $eStmt->fetchAll();

// Fetch guide bookings
$gStmt = $pdo->prepare('
    SELECT gb.*, g.name AS guide_name, g.city AS guide_city, g.profile_image, g.languages,
           a.name AS attraction_name
    FROM guide_bookings gb
    JOIN guides g ON gb.guide_id = g.id
    LEFT JOIN attractions a ON gb.attraction_id = a.id
    WHERE gb.user_id = :uid
    ORDER BY gb.booking_date DESC
');
$gStmt->execute(['uid' => $_SESSION['user_id']]);
$guideBookings = $gStmt->fetchAll();

// Increment cancelled_view_count for all cancelled bookings displayed in this view
$incTransport = [];
foreach ($transportBookings as $tb) {
    if ($tb['status'] === 'cancelled') {
        $incTransport[] = (int) $tb['booking_id'];
    }
}
if (!empty($incTransport)) {
    $inT = implode(',', $incTransport);
    $pdo->exec("UPDATE bookings SET cancelled_view_count = cancelled_view_count + 1 WHERE id IN ($inT)");
}

$incEvents = [];
foreach ($eventBookings as $eb) {
    if ($eb['status'] === 'cancelled') {
        $incEvents[] = (int) $eb['event_booking_id'];
    }
}
if (!empty($incEvents)) {
    $inE = implode(',', $incEvents);
    $pdo->exec("UPDATE event_bookings SET cancelled_view_count = cancelled_view_count + 1 WHERE id IN ($inE)");
}

$full_nav = false;
$page_title = 'My Bookings & Refunds — Wayfare';
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title><?= h($page_title) ?></title>
<link rel="preconnect" href="https://fonts.googleapis.com">
<link href="https://fonts.googleapis.com/css2?family=Big+Shoulders+Display:wght@700;800;900&family=IBM+Plex+Sans:wght@400;500;600;700&display=swap" rel="stylesheet">
<link rel="stylesheet" href="style.css">
</head>
<body>

<?php include __DIR__ . '/includes/header.php'; ?>

<section class="section">
  <div class="section-head">
    <p class="eyebrow">Your Account &amp; E-Tickets</p>
    <h2>My Bookings</h2>
    <p class="results-summary">Hi <strong><?= h($_SESSION['user_name']) ?></strong>, manage your journeys, event passes, and refund transactions.</p>
  </div>

  <?php if ($cancel_message): ?>
    <div class="alert-box alert-success"><?= h($cancel_message) ?></div>
  <?php endif; ?>
  <?php if ($cancel_error): ?>
    <div class="alert-box alert-error"><?= h($cancel_error) ?></div>
  <?php endif; ?>

  <!-- Policy Reminder Banner -->
  <div style="background:#f8fafc; border:1px solid #e2e8f0; border-radius:12px; padding:14px 18px; margin-bottom:24px; display:flex; align-items:center; justify-content:space-between; flex-wrap:wrap; gap:10px;">
    <div>
      <strong style="color:var(--dark); font-size:13.5px;">Wayfare Cancellation &amp; Refund Policy:</strong>
      <p style="font-size:12.5px; color:var(--gray); margin:2px 0 0;">
        You can cancel any booking at any time. A <strong>30% cancellation fee</strong> is deducted from the total ticket fare, and the remaining <strong>70% refund</strong> is immediately credited back to your original payment method.
      </p>
    </div>
    <span style="background:#e0f2fe; color:#0369a1; font-weight:700; font-size:12px; padding:4px 12px; border-radius:999px;">
      70% Refund Guarantee
    </span>
  </div>

  <!-- Tab Navigation -->
  <div class="bookings-tab-nav">
    <a href="?tab=transport" class="booking-tab-link <?= ($active_tab !== 'events' && $active_tab !== 'guides') ? 'active' : '' ?>">
      Transport Tickets (<?= count($transportBookings) ?>)
    </a>
    <a href="?tab=events" class="booking-tab-link <?= $active_tab === 'events' ? 'active' : '' ?>">
      Event Passes (<?= count($eventBookings) ?>)
    </a>
    <a href="?tab=guides" class="booking-tab-link <?= $active_tab === 'guides' ? 'active' : '' ?>">
      Tour Guides (<?= count($guideBookings) ?>)
    </a>
  </div>

  <!-- TRANSPORT BOOKINGS VIEW -->
  <?php if ($active_tab !== 'events' && $active_tab !== 'guides'): ?>
    <?php if ($transportBookings): ?>
      <div class="grid-3">
        <?php foreach ($transportBookings as $b): 
          $isCancelled = ($b['status'] === 'cancelled');
          $totalFare = (float) $b['total_price'];
          if ($totalFare <= 0) {
              $multiplier = 1.0;
              if ($b['travel_class'] === 'Business' && $b['type'] === 'flight') $multiplier = 1.85;
              elseif ($b['travel_class'] === 'Business' && $b['type'] === 'train') $multiplier = 1.45;
              elseif ($b['travel_class'] === 'AC Sleeper') $multiplier = 1.95;
              elseif ($b['travel_class'] === 'First Class') $multiplier = 2.4;
              
              $seatsCount = !empty($b['seat_numbers']) ? count(explode(',', $b['seat_numbers'])) : 1;
              $totalFare = $b['base_price'] * $multiplier * $seatsCount;
          }
          $fee30 = round($totalFare * 0.30, 2);
          $ref70 = round($totalFare * 0.70, 2);
        ?>
          <div class="card route-card booking-card" style="<?= $isCancelled ? 'border-color:#fca5a5; opacity:0.92;' : '' ?>">
            <div class="route-top">
              <span class="route-tag"><?= h(ucfirst($b['type'])) ?> &bull; <?= h($b['travel_class']) ?></span>
              <div style="text-align:right;">
                <strong>Rs <?= number_format($totalFare) ?></strong>
                <span style="display:block; font-size:11px; color:var(--gray);"><?= h($b['payment_method']) ?></span>
              </div>
            </div>

            <!-- Status Indicator -->
            <div style="margin-top:6px; display:flex; align-items:center; gap:8px; flex-wrap:wrap;">
              <?php if ($isCancelled): ?>
                <span style="display:inline-block; background:#fee2e2; color:#991b1b; font-size:11px; font-weight:800; text-transform:uppercase; padding:3px 10px; border-radius:999px;">
                  Cancelled &bull; 70% Refunded
                </span>
                <span style="font-size:11px; color:#64748b; background:#f1f5f9; border:1px solid #e2e8f0; padding:2px 8px; border-radius:6px;">
                  <?= $b['cancelled_view_count'] == 0 ? 'Refund Notice (View 1 of 2)' : 'Refund Notice (Final View 2 of 2)' ?>
                </span>
              <?php else: ?>
                <span style="display:inline-block; background:#dcfce7; color:#15803d; font-size:11px; font-weight:800; text-transform:uppercase; padding:3px 10px; border-radius:999px;">
                  Active &bull; Confirmed
                </span>
              <?php endif; ?>
            </div>

            <div class="route-path"><?= h($b['from_city']) ?> &rarr; <?= h($b['to_city']) ?></div>
            <div class="route-meta">
              <strong><?= h($b['operator']) ?></strong><br>
              <?= h($b['duration']) ?> &bull; Departs <?= h($b['departs']) ?>
            </div>
            
            <div class="booking-details">
              <span class="booking-detail-item">
                <strong>Travel Date:</strong> <?= $b['travel_date'] ? h($b['travel_date']) : 'Flexible / Today' ?>
              </span>
              <span class="booking-detail-item">
                <strong>Seat Number(s):</strong> <?= $b['seat_numbers'] ? '<code>' . h($b['seat_numbers']) . '</code>' : 'Standard Coach' ?>
              </span>
              <span class="booking-detail-item">
                <strong>Passengers:</strong> <?= h($b['passengers']) ?>
              </span>
              <span class="booking-detail-item">
                <strong>Booked:</strong> <?= date('M j, Y - g:i A', strtotime($b['booked_at'])) ?>
              </span>
            </div>

            <?php if ($isCancelled): ?>
              <!-- Cancelled Financial Breakdown -->
              <div style="background:#fef2f2; border:1px solid #fecaca; border-radius:8px; padding:12px; margin-top:14px; font-size:12px;">
                <div style="display:flex; justify-content:space-between; margin-bottom:4px; color:#475569;">
                  <span>Original Total Paid:</span>
                  <strong>Rs <?= number_format($totalFare) ?></strong>
                </div>
                <div style="display:flex; justify-content:space-between; margin-bottom:4px; color:#b91c1c;">
                  <span>30% Cancellation Fee Deducted:</span>
                  <strong>- Rs <?= number_format($b['cancellation_fee'] > 0 ? $b['cancellation_fee'] : $fee30) ?></strong>
                </div>
                <div style="display:flex; justify-content:space-between; color:#15803d; font-weight:700; border-top:1px dashed #fca5a5; padding-top:5px; margin-top:4px; font-size:13px;">
                  <span>70% Refund Returned:</span>
                  <span>+ Rs <?= number_format($b['refund_amount'] > 0 ? $b['refund_amount'] : $ref70) ?></span>
                </div>
                <div style="font-size:11px; color:#991b1b; margin-top:6px;">
                  Refunded to: <strong><?= h($b['payment_method']) ?></strong>
                  <?php if ($b['cancelled_at']): ?>
                    &bull; <?= date('M j, Y', strtotime($b['cancelled_at'])) ?>
                  <?php endif; ?>
                </div>
              </div>
              <div style="margin-top:12px;">
                <a href="ticket.php?id=<?= $b['booking_id'] ?>&type=transport" class="btn" style="display:block; text-align:center; background:#475569; padding:8px 14px; font-size:13px;">
                  View Cancellation Receipt
                </a>
              </div>
            <?php else: ?>
              <!-- Active Ticket QR and Actions -->
              <div class="qr-ticket-box">
                <div class="qr-mock">QR</div>
                <div class="qr-code-text">
                  <strong>WAYFARE E-TICKET</strong>
                  <span>REF: WF-TR-<?= str_pad($b['booking_id'], 5, '0', STR_PAD_LEFT) ?></span>
                </div>
              </div>

              <div style="display:grid; grid-template-columns:1fr 1fr; gap:8px; margin-top:14px;">
                <a href="ticket.php?id=<?= $b['booking_id'] ?>&type=transport" class="btn" style="text-align:center; padding:8px 10px; font-size:12.5px;">
                  View E-Ticket
                </a>
                <form method="post" style="margin:0;">
                  <input type="hidden" name="cancel_booking_id" value="<?= (int) $b['booking_id'] ?>">
                  <button type="submit" class="btn cancel-btn" style="width:100%; padding:8px 10px; font-size:12.5px; background:#ef4444; color:#fff;"
                          onclick="return confirm('Cancel this booking?\n\n- Total Fare: Rs <?= number_format($totalFare) ?>\n- 30% Cancellation Fee: Rs <?= number_format($fee30) ?>\n- 70% Refund to <?= addslashes($b['payment_method']) ?>: Rs <?= number_format($ref70) ?>\n\nAre you sure you want to proceed?')">
                    Cancel (70% Refund)
                  </button>
                </form>
              </div>
            <?php endif; ?>
          </div>
        <?php endforeach; ?>
      </div>
    <?php else: ?>
      <div class="card" style="text-align:center; padding:50px 24px;">
        <p style="font-size:18px; margin-bottom:12px; font-weight:700; color:var(--gray);">No Trips</p>
        <h3 style="margin-bottom:8px;">No transport bookings yet</h3>
        <p>Search bus, flight, or train routes and book your seats!</p>
        <a href="index.php" class="btn" style="margin-top:20px;">Search Travel Tickets</a>
      </div>
    <?php endif; ?>

  <!-- EVENT TICKETS VIEW -->
  <?php else: ?>
    <?php if ($eventBookings): ?>
      <div class="grid-3">
        <?php foreach ($eventBookings as $eb): 
          $isCancelled = ($eb['status'] === 'cancelled');
          $totalPrice = (float) $eb['total_price'];
          $fee30 = round($totalPrice * 0.30, 2);
          $ref70 = round($totalPrice * 0.70, 2);
        ?>
          <div class="card route-card booking-card" style="<?= $isCancelled ? 'border-color:#fca5a5; opacity:0.92;' : '' ?>">
            <div class="route-top">
              <span class="route-tag" style="background:#e0f2fe; color:#0369a1;"><?= h($eb['category']) ?></span>
              <div style="text-align:right;">
                <strong>Rs <?= number_format($totalPrice) ?></strong>
                <span style="display:block; font-size:11px; color:var(--gray);"><?= h($eb['payment_method']) ?></span>
              </div>
            </div>

            <!-- Status Indicator -->
            <div style="margin-top:6px; display:flex; align-items:center; gap:8px; flex-wrap:wrap;">
              <?php if ($isCancelled): ?>
                <span style="display:inline-block; background:#fee2e2; color:#991b1b; font-size:11px; font-weight:800; text-transform:uppercase; padding:3px 10px; border-radius:999px;">
                  Cancelled &bull; 70% Refunded
                </span>
                <span style="font-size:11px; color:#64748b; background:#f1f5f9; border:1px solid #e2e8f0; padding:2px 8px; border-radius:6px;">
                  <?= $eb['cancelled_view_count'] == 0 ? 'Refund Notice (View 1 of 2)' : 'Refund Notice (Final View 2 of 2)' ?>
                </span>
              <?php else: ?>
                <span style="display:inline-block; background:#dcfce7; color:#15803d; font-size:11px; font-weight:800; text-transform:uppercase; padding:3px 10px; border-radius:999px;">
                  Active &bull; Confirmed
                </span>
              <?php endif; ?>
            </div>

            <div class="route-path"><?= h($eb['event_title']) ?></div>
            <div class="route-meta">
              <strong><?= h($eb['venue']) ?></strong>, <?= h($eb['city']) ?><br>
              <?= date('M j, Y', strtotime($eb['event_date'])) ?> &bull; <?= h($eb['event_time']) ?>
            </div>

            <div class="booking-details">
              <span class="booking-detail-item">
                <strong>Tier:</strong> <?= h($eb['ticket_type']) ?>
              </span>
              <span class="booking-detail-item">
                <strong>Quantity:</strong> <?= (int) $eb['quantity'] ?> ticket<?= $eb['quantity'] > 1 ? 's' : '' ?>
              </span>
              <span class="booking-detail-item">
                <strong>Unit Price:</strong> Rs <?= number_format($eb['unit_price']) ?>
              </span>
              <span class="booking-detail-item">
                <strong>Purchased:</strong> <?= date('M j, Y - g:i A', strtotime($eb['booked_at'])) ?>
              </span>
            </div>

            <?php if ($isCancelled): ?>
              <!-- Cancelled Financial Breakdown -->
              <div style="background:#fef2f2; border:1px solid #fecaca; border-radius:8px; padding:12px; margin-top:14px; font-size:12px;">
                <div style="display:flex; justify-content:space-between; margin-bottom:4px; color:#475569;">
                  <span>Original Total Paid:</span>
                  <strong>Rs <?= number_format($totalPrice) ?></strong>
                </div>
                <div style="display:flex; justify-content:space-between; margin-bottom:4px; color:#b91c1c;">
                  <span>30% Cancellation Fee Deducted:</span>
                  <strong>- Rs <?= number_format($eb['cancellation_fee'] > 0 ? $eb['cancellation_fee'] : $fee30) ?></strong>
                </div>
                <div style="display:flex; justify-content:space-between; color:#15803d; font-weight:700; border-top:1px dashed #fca5a5; padding-top:5px; margin-top:4px; font-size:13px;">
                  <span>70% Refund Returned:</span>
                  <span>+ Rs <?= number_format($eb['refund_amount'] > 0 ? $eb['refund_amount'] : $ref70) ?></span>
                </div>
                <div style="font-size:11px; color:#991b1b; margin-top:6px;">
                  Refunded to: <strong><?= h($eb['payment_method']) ?></strong>
                  <?php if ($eb['cancelled_at']): ?>
                    &bull; <?= date('M j, Y', strtotime($eb['cancelled_at'])) ?>
                  <?php endif; ?>
                </div>
              </div>
              <div style="margin-top:12px;">
                <a href="ticket.php?id=<?= $eb['event_booking_id'] ?>&type=event" class="btn" style="display:block; text-align:center; background:#475569; padding:8px 14px; font-size:13px;">
                  View Cancellation Receipt
                </a>
              </div>
            <?php else: ?>
              <!-- Active QR Code and Actions -->
              <div class="qr-ticket-box">
                <div class="qr-mock">QR</div>
                <div class="qr-code-text">
                  <strong>DIGITAL EVENT PASS</strong>
                  <span>CODE: <strong><?= h($eb['booking_code']) ?></strong></span>
                </div>
              </div>

              <div style="display:grid; grid-template-columns:1fr 1fr; gap:8px; margin-top:14px;">
                <a href="ticket.php?id=<?= $eb['event_booking_id'] ?>&type=event" class="btn" style="text-align:center; padding:8px 10px; font-size:12.5px;">
                  View Pass
                </a>
                <form method="post" style="margin:0;">
                  <input type="hidden" name="cancel_event_booking_id" value="<?= (int) $eb['event_booking_id'] ?>">
                  <button type="submit" class="btn cancel-btn" style="width:100%; padding:8px 10px; font-size:12.5px; background:#ef4444; color:#fff;"
                          onclick="return confirm('Cancel these event tickets?\n\n- Total Fare: Rs <?= number_format($totalPrice) ?>\n- 30% Fee Deducted: Rs <?= number_format($fee30) ?>\n- 70% Refund to <?= addslashes($eb['payment_method']) ?>: Rs <?= number_format($ref70) ?>\n\nAre you sure you want to proceed?')">
                    Cancel (70% Refund)
                  </button>
                </form>
              </div>
            <?php endif; ?>
          </div>
        <?php endforeach; ?>
      </div>
    <?php else: ?>
      <div class="card" style="text-align:center; padding:50px 24px;">
        <p style="font-size:18px; margin-bottom:12px; font-weight:700; color:var(--gray);">No Passes</p>
        <h3 style="margin-bottom:8px;">No event passes yet</h3>
        <p>Explore exciting upcoming concerts, sports events, and festivals!</p>
        <a href="events.php" class="btn" style="margin-top:20px;">Browse Live Events</a>
      </div>
    <?php endif; ?>
  <?php endif; ?>

  <!-- TOUR GUIDES VIEW -->
  <?php if ($active_tab === 'guides'): ?>
    <?php if (!empty($guideBookings)): ?>
      <div class="grid-3">
        <?php foreach ($guideBookings as $gb): ?>
          <div class="card route-card booking-card">
            <div class="route-top">
              <span class="route-tag" style="background:#ecfdf5; color:#065f46;">🧭 Tour Guide</span>
              <div style="text-align:right;">
                <strong>Rs <?= number_format($gb['guide_fee']) ?></strong>
                <span style="display:block; font-size:11px; color:var(--gray);">Paid</span>
              </div>
            </div>

            <div style="display:flex; gap:12px; align-items:center; margin-bottom:14px;">
              <img src="<?= h($gb['profile_image'] ?: 'folk.jpg') ?>" alt="<?= h($gb['guide_name']) ?>" style="width:50px; height:50px; border-radius:50%; object-fit:cover; border:2px solid var(--primary);">
              <div>
                <h4 style="margin:0; font-size:16px; font-weight:800;"><?= h($gb['guide_name']) ?></h4>
                <span style="font-size:12px; color:var(--gray);">📍 <?= h($gb['guide_city']) ?></span>
              </div>
            </div>

            <div class="route-cities">
              <div>
                <span class="route-time">Date: <?= date('M j, Y', strtotime($gb['booking_date'])) ?></span>
                <span class="route-city-name"><?= h($gb['duration']) ?></span>
              </div>
            </div>

            <?php if ($gb['attraction_name']): ?>
              <div style="background:#f8fafc; border:1px solid #e2e8f0; border-radius:8px; padding:8px 12px; font-size:12.5px; margin-bottom:12px;">
                🏛️ Sight: <strong><?= h($gb['attraction_name']) ?></strong>
              </div>
            <?php endif; ?>

            <div class="booking-meta-grid" style="grid-template-columns:1fr; font-size:12px;">
              <div>
                <span class="meta-label">Status</span>
                <span class="meta-val" style="color:#15803d; font-weight:700;">✓ <?= ucfirst(h($gb['status'])) ?></span>
              </div>
            </div>
          </div>
        <?php endforeach; ?>
      </div>
    <?php else: ?>
      <div class="card" style="text-align:center; padding:50px 24px;">
        <p style="font-size:18px; margin-bottom:12px; font-weight:700; color:var(--gray);">No Guides Hired</p>
        <h3 style="margin-bottom:8px;">No tour guides booked yet</h3>
        <p>Explore Pakistan's wonders with certified local historians and mountain trek guides!</p>
        <a href="guides.php" class="btn" style="margin-top:20px;">Browse Tour Guides</a>
      </div>
    <?php endif; ?>
  <?php endif; ?>

</section>

<?php include __DIR__ . '/includes/footer_simple.php'; ?>

</body>
</html>

