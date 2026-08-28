<?php
require_once __DIR__ . '/config.php';

if (!is_logged_in()) {
    $_SESSION['redirect_after_login'] = $_SERVER['REQUEST_URI'] ?? 'my_bookings.php';
    header('Location: signin.php');
    exit;
}

$type = $_GET['type'] ?? 'transport';
$id   = (int) ($_GET['id'] ?? 0);
$ticket_data = null;

if ($type === 'event') {
    $stmt = $pdo->prepare(
        'SELECT eb.*, e.title AS event_title, e.venue, e.city, e.event_date, e.event_time, e.category, e.description,
                et.ticket_type, et.price AS unit_price, u.name AS passenger_name, u.email AS passenger_email
         FROM event_bookings eb
         INNER JOIN events e ON eb.event_id = e.id
         INNER JOIN event_tickets et ON eb.ticket_id = et.id
         INNER JOIN users u ON eb.user_id = u.id
         WHERE eb.id = :id AND eb.user_id = :uid'
    );
    $stmt->execute(['id' => $id, 'uid' => $_SESSION['user_id']]);
    $ticket_data = $stmt->fetch();
} else {
    $stmt = $pdo->prepare(
        'SELECT b.*, r.type AS route_type, r.from_city, r.to_city, r.operator, r.price AS base_price, r.duration, r.departs,
                u.name AS passenger_name, u.email AS passenger_email,
                g.name AS guide_name, g.languages AS guide_languages
         FROM bookings b
         INNER JOIN routes r ON b.route_id = r.id
         INNER JOIN users u ON b.user_id = u.id
         LEFT JOIN guides g ON b.guide_id = g.id
         WHERE b.id = :id AND b.user_id = :uid'
    );
    $stmt->execute(['id' => $id, 'uid' => $_SESSION['user_id']]);
    $ticket_data = $stmt->fetch();
}

if (!$ticket_data) {
    header('Location: my_bookings.php');
    exit;
}

$page_title = 'Official E-Ticket — Wayfare';
$is_event = ($type === 'event');

// Reference Code
$ref_code = $is_event 
    ? $ticket_data['booking_code'] 
    : 'WF-' . strtoupper(substr($ticket_data['route_type'], 0, 2)) . '-' . str_pad($ticket_data['id'], 6, '0', STR_PAD_LEFT);

// Calculate price directly from stored total_price
$total_fare = (float) $ticket_data['total_price'];
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title><?= h($page_title) ?> (<?= h($ref_code) ?>)</title>
<link rel="preconnect" href="https://fonts.googleapis.com">
<link href="https://fonts.googleapis.com/css2?family=Big+Shoulders+Display:wght@700;800;900&family=IBM+Plex+Sans:wght@400;500;600;700&family=Libre+Barcode+128+Text&display=swap" rel="stylesheet">
<link rel="stylesheet" href="style.css">
<style>
  body {
    background: #eef2f6;
  }
  .ticket-page-wrap {
    max-width: 820px;
    margin: 40px auto 60px;
    padding: 0 20px;
  }
  .ticket-actions-bar {
    display: flex;
    justify-content: space-between;
    align-items: center;
    margin-bottom: 24px;
  }
  .ticket-boarding-pass {
    background: #ffffff;
    border-radius: 20px;
    box-shadow: 0 15px 40px rgba(0,0,0,0.12);
    overflow: hidden;
    border: 1px solid #e2e8f0;
    position: relative;
  }
  .pass-header {
    background: linear-gradient(135deg, navy, steelblue);
    color: #ffffff;
    padding: 26px 32px;
    display: flex;
    justify-content: space-between;
    align-items: center;
  }
  .pass-logo {
    font-family: 'Big Shoulders Display', sans-serif;
    font-size: 28px;
    font-weight: 900;
    text-transform: uppercase;
    display: flex;
    align-items: center;
    gap: 10px;
    color: #ffffff;
  }
  .pass-badge {
    background: rgba(255, 255, 255, 0.2);
    backdrop-filter: blur(8px);
    border: 1px solid rgba(255, 255, 255, 0.4);
    padding: 6px 14px;
    border-radius: 999px;
    font-size: 12px;
    font-weight: 700;
    text-transform: uppercase;
    letter-spacing: 0.08em;
  }
  .pass-body {
    padding: 32px;
  }
  .route-visual-banner {
    display: flex;
    justify-content: space-between;
    align-items: center;
    padding-bottom: 24px;
    border-bottom: 2px dashed #cbd5e1;
    margin-bottom: 28px;
  }
  .route-city-block strong {
    font-family: 'Big Shoulders Display', sans-serif;
    font-size: 38px;
    display: block;
    color: navy;
    line-height: 1;
  }
  .route-city-block span {
    font-size: 13px;
    color: #64748b;
    font-weight: 600;
    text-transform: uppercase;
  }
  .route-arrow-center {
    text-align: center;
  }
  .route-arrow-line {
    font-size: 24px;
    color: steelblue;
    font-weight: 700;
  }
  .route-transport-mode {
    font-size: 11px;
    text-transform: uppercase;
    font-weight: 700;
    background: #e0f2fe;
    color: #0369a1;
    padding: 3px 10px;
    border-radius: 999px;
    display: inline-block;
  }

  .pass-grid {
    display: grid;
    grid-template-columns: repeat(3, 1fr);
    gap: 24px;
    margin-bottom: 28px;
  }
  .pass-info-item label {
    font-size: 11px;
    text-transform: uppercase;
    font-weight: 700;
    color: #64748b;
    display: block;
    margin-bottom: 4px;
    letter-spacing: 0.05em;
  }
  .pass-info-item strong {
    font-size: 16px;
    color: #0f172a;
    display: block;
  }
  .pass-info-item .highlight {
    color: steelblue;
    font-family: 'Big Shoulders Display', sans-serif;
    font-size: 22px;
  }

  .pass-footer {
    background: #f8fafc;
    border-top: 2px dashed #cbd5e1;
    padding: 24px 32px;
    display: flex;
    justify-content: space-between;
    align-items: center;
  }
  .barcode-display {
    font-family: monospace;
    font-size: 14px;
    letter-spacing: 0.15em;
    color: #334155;
  }
  .barcode-graphic {
    height: 40px;
    background: repeating-linear-gradient(90deg, #1e293b, #1e293b 2px, transparent 2px, transparent 4px, #1e293b 4px, #1e293b 7px, transparent 7px, transparent 8px);
    width: 220px;
    margin-bottom: 4px;
  }
  .status-confirmed {
    display: inline-flex;
    align-items: center;
    gap: 6px;
    background: #ecfdf5;
    color: #047857;
    border: 1px solid #a7f3d0;
    padding: 6px 14px;
    border-radius: 999px;
    font-weight: 700;
    font-size: 13px;
  }

  /* Print Styles */
  @media print {
    body {
      background: #ffffff !important;
    }
    .navbar, footer, .ticket-actions-bar, body::before, body::after {
      display: none !important;
    }
    .ticket-page-wrap {
      max-width: 100%;
      margin: 0;
      padding: 0;
    }
    .ticket-boarding-pass {
      box-shadow: none !important;
      border: 1.5px solid #000000 !important;
    }
    .pass-header {
      background: #0f172a !important;
      -webkit-print-color-adjust: exact;
      print-color-adjust: exact;
    }
  }
</style>
</head>
<body>

<?php include __DIR__ . '/includes/header.php'; ?>

<div class="ticket-page-wrap">
  <div class="ticket-actions-bar">
    <a href="my_bookings.php?tab=<?= $is_event ? 'events' : 'transport' ?>" class="back-link" style="margin:0;">
      &larr; Back to My Bookings
    </a>
    <button onclick="window.print()" class="btn" style="padding:10px 22px; font-size:14px;">
      Print / Save PDF E-Ticket
    </button>
  </div>

  <div class="ticket-boarding-pass">
    <div class="pass-header">
      <div class="pass-logo">
        <span class="logo-box" style="background:#ffffff; border-radius:4px;"></span>
        Wayfare <?= $is_event ? 'Digital Event Pass' : 'Official Boarding Pass' ?>
      </div>
      <div class="pass-badge">
        <?= $is_event ? h($ticket_data['category']) : strtoupper(h($ticket_data['route_type'])) ?>
      </div>
    </div>

    <div class="pass-body">
      <?php if (!$is_event): ?>
        <!-- Transport Journey Route Banner -->
        <div class="route-visual-banner">
          <div class="route-city-block">
            <span>Origin</span>
            <strong><?= h($ticket_data['from_city']) ?></strong>
          </div>
          <div class="route-arrow-center">
            <span class="route-transport-mode"><?= ucfirst(h($ticket_data['route_type'])) ?> Service</span>
            <div class="route-arrow-line">&xrarr;</div>
            <span style="font-size:12px; color:#64748b; font-weight:600;"><?= h($ticket_data['duration']) ?></span>
          </div>
          <div class="route-city-block" style="text-align:right;">
            <span>Destination</span>
            <strong><?= h($ticket_data['to_city']) ?></strong>
          </div>
        </div>

        <div class="pass-grid">
          <div class="pass-info-item">
            <label>Passenger Name</label>
            <strong><?= h($ticket_data['passenger_name']) ?></strong>
          </div>
          <div class="pass-info-item">
            <label>Travel Date</label>
            <strong><?= $ticket_data['travel_date'] ? date('M j, Y', strtotime($ticket_data['travel_date'])) : 'Confirmed Schedule' ?></strong>
          </div>
          <div class="pass-info-item">
            <label>Departure Time</label>
            <strong class="highlight"><?= h($ticket_data['departs']) ?></strong>
          </div>

          <div class="pass-info-item">
            <label>Operator / Fleet</label>
            <strong><?= h($ticket_data['operator']) ?></strong>
          </div>
          <div class="pass-info-item">
            <label>Travel Class</label>
            <strong><?= h($ticket_data['travel_class']) ?></strong>
          </div>
          <div class="pass-info-item">
            <label>Confirmed Seat Number(s)</label>
            <strong class="highlight" style="color:seagreen;"><?= h($ticket_data['seat_numbers'] ?: 'Standard Coach') ?></strong>
          </div>

          <div class="pass-info-item">
            <label>Payment Method</label>
            <strong><?= h($ticket_data['payment_method'] ?? 'Credit / Debit Card') ?></strong>
          </div>
          <div class="pass-info-item">
            <label>Total Amount Paid</label>
            <strong>Rs <?= number_format($total_fare) ?></strong>
          </div>
          <div class="pass-info-item">
            <label>Booking Reference (PNR)</label>
            <strong style="font-family:monospace; color:navy;"><?= h($ref_code) ?></strong>
          </div>
        </div>

        <?php if ($ticket_data['status'] === 'cancelled'): ?>
          <div style="background:#fef2f2; border:1.5px solid #fca5a5; border-radius:12px; padding:16px 20px; margin:20px 0 10px;">
            <div style="display:flex; align-items:center; justify-content:space-between; margin-bottom:10px;">
              <strong style="color:#991b1b; font-size:14px; text-transform:uppercase;">Ticket Cancelled — Refund Summary</strong>
              <span style="background:#fee2e2; color:#b91c1c; font-size:11px; font-weight:800; padding:3px 10px; border-radius:999px;">70% Refund Credited</span>
            </div>
            <div style="display:grid; grid-template-columns:repeat(auto-fit, minmax(140px, 1fr)); gap:12px; font-size:12.5px;">
              <div>
                <span style="color:#64748b; display:block;">Original Total:</span>
                <strong>Rs <?= number_format($total_fare) ?></strong>
              </div>
              <div>
                <span style="color:#b91c1c; display:block;">30% Cancellation Fee:</span>
                <strong style="color:#b91c1c;">- Rs <?= number_format($ticket_data['cancellation_fee'] > 0 ? $ticket_data['cancellation_fee'] : round($total_fare * 0.30, 2)) ?></strong>
              </div>
              <div>
                <span style="color:#15803d; display:block;">70% Refund Returned:</span>
                <strong style="color:#15803d;">+ Rs <?= number_format($ticket_data['refund_amount'] > 0 ? $ticket_data['refund_amount'] : round($total_fare * 0.70, 2)) ?></strong>
              </div>
              <div>
                <span style="color:#64748b; display:block;">Refund Destination:</span>
                <strong><?= h($ticket_data['payment_method']) ?></strong>
              </div>
            </div>
          </div>
        <?php endif; ?>

      <?php else: ?>
        <!-- Event Ticket Banner -->
        <div class="route-visual-banner">
          <div>
            <span style="font-size:12px; text-transform:uppercase; font-weight:700; color:steelblue;">Confirmed Event Pass</span>
            <strong style="font-family:'Big Shoulders Display',sans-serif; font-size:32px; color:navy; display:block; margin-top:2px;">
              <?= h($ticket_data['event_title']) ?>
            </strong>
          </div>
          <div style="text-align:right;">
            <span class="route-transport-mode" style="background:#fce7f3; color:#be185d;"><?= h($ticket_data['category']) ?></span>
          </div>
        </div>

        <div class="pass-grid">
          <div class="pass-info-item">
            <label>Ticket Holder</label>
            <strong><?= h($ticket_data['passenger_name']) ?></strong>
          </div>
          <div class="pass-info-item">
            <label>Event Date</label>
            <strong><?= date('l, M j, Y', strtotime($ticket_data['event_date'])) ?></strong>
          </div>
          <div class="pass-info-item">
            <label>Door / Show Time</label>
            <strong class="highlight"><?= h($ticket_data['event_time']) ?></strong>
          </div>

          <div class="pass-info-item" style="grid-column: span 2;">
            <label>Venue Location</label>
            <strong><?= h($ticket_data['venue']) ?>, <?= h($ticket_data['city']) ?></strong>
          </div>
          <div class="pass-info-item">
            <label>Ticket Tier</label>
            <strong class="highlight" style="color:seagreen;"><?= h($ticket_data['ticket_type']) ?></strong>
          </div>

          <div class="pass-info-item">
            <label>Quantity of Passes</label>
            <strong><?= (int) $ticket_data['quantity'] ?> Person<?= $ticket_data['quantity'] > 1 ? 's' : '' ?></strong>
          </div>
          <div class="pass-info-item">
            <label>Payment Method</label>
            <strong><?= h($ticket_data['payment_method'] ?? 'Credit / Debit Card') ?></strong>
          </div>
          <div class="pass-info-item">
            <label>Total Price Paid</label>
            <strong>Rs <?= number_format($total_fare) ?></strong>
          </div>
          <div class="pass-info-item">
            <label>Pass Access Code</label>
            <strong style="font-family:monospace; color:navy;"><?= h($ref_code) ?></strong>
          </div>
        </div>

        <?php if ($ticket_data['status'] === 'cancelled'): ?>
          <div style="background:#fef2f2; border:1.5px solid #fca5a5; border-radius:12px; padding:16px 20px; margin:20px 0 10px;">
            <div style="display:flex; align-items:center; justify-content:space-between; margin-bottom:10px;">
              <strong style="color:#991b1b; font-size:14px; text-transform:uppercase;">Pass Cancelled — Refund Summary</strong>
              <span style="background:#fee2e2; color:#b91c1c; font-size:11px; font-weight:800; padding:3px 10px; border-radius:999px;">70% Refund Credited</span>
            </div>
            <div style="display:grid; grid-template-columns:repeat(auto-fit, minmax(140px, 1fr)); gap:12px; font-size:12.5px;">
              <div>
                <span style="color:#64748b; display:block;">Original Total:</span>
                <strong>Rs <?= number_format($total_fare) ?></strong>
              </div>
              <div>
                <span style="color:#b91c1c; display:block;">30% Cancellation Fee:</span>
                <strong style="color:#b91c1c;">- Rs <?= number_format($ticket_data['cancellation_fee'] > 0 ? $ticket_data['cancellation_fee'] : round($total_fare * 0.30, 2)) ?></strong>
              </div>
              <div>
                <span style="color:#15803d; display:block;">70% Refund Returned:</span>
                <strong style="color:#15803d;">+ Rs <?= number_format($ticket_data['refund_amount'] > 0 ? $ticket_data['refund_amount'] : round($total_fare * 0.70, 2)) ?></strong>
              </div>
              <div>
                <span style="color:#64748b; display:block;">Refund Destination:</span>
                <strong><?= h($ticket_data['payment_method']) ?></strong>
              </div>
            </div>
          </div>
        <?php endif; ?>
      <?php endif; ?>

      <p style="font-size:12px; color:#94a3b8; margin:0; border-top:1px solid #f1f5f9; padding-top:16px;">
        Please present this digital pass or a printed copy along with a valid photo ID upon boarding / entry.
      </p>
    </div>

    <div class="pass-footer">
      <div>
        <div class="barcode-graphic"></div>
        <div class="barcode-display"><?= h($ref_code) ?>-WAYFARE-VALIDATED</div>
      </div>
      <div>
        <?php if ($ticket_data['status'] === 'cancelled'): ?>
          <span class="status-confirmed" style="background:#fee2e2; color:#991b1b; border-color:#fca5a5;">
            ✕ CANCELLED &bull; 70% REFUNDED
          </span>
        <?php else: ?>
          <span class="status-confirmed">
            ✓ CONFIRMED &amp; ISSUED
          </span>
        <?php endif; ?>
      </div>
    </div>
  </div>
</div>

<?php include __DIR__ . '/includes/footer_simple.php'; ?>

</body>
</html>
