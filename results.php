<?php
require_once __DIR__ . '/config.php';

$valid_types = [
    'bus'    => ['label' => 'Bus tickets',    'heading' => 'Available buses'],
    'train'  => ['label' => 'Train tickets',  'heading' => 'Available trains'],
    'flight' => ['label' => 'Flight tickets', 'heading' => 'Available flights'],
];

$type = $_GET['type'] ?? 'bus';
if (!array_key_exists($type, $valid_types)) {
    $type = 'bus';
}

$from           = trim($_GET['from'] ?? 'Lahore');
$to             = trim($_GET['to']   ?? 'Islamabad');
$date           = trim($_GET['date'] ?? '');
$passengers_req = trim($_GET['passengers'] ?? '1 passenger');

$booking_message = '';
$booking_error   = '';
$new_booking_id  = null;

// Handle booking submission
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['route_id'])) {
    if (!is_logged_in()) {
        $_SESSION['redirect_after_login'] = $_SERVER['REQUEST_URI'];
        header('Location: signin.php');
        exit;
    }

    $route_id     = (int) $_POST['route_id'];
    $seat_numbers = trim($_POST['seat_numbers'] ?? '');
    $travel_class = trim($_POST['travel_class'] ?? 'Economy');
    $passengers   = trim($_POST['passengers'] ?? $passengers_req);
    $travel_date  = $date !== '' ? $date : date('Y-m-d');
    $guide_id     = (int) ($_POST['guide_id'] ?? 0);

    // Payment details
    $payment_method = trim($_POST['payment_method'] ?? 'Card');
    $card_number    = preg_replace('/\s+/', '', trim($_POST['card_number'] ?? ''));
    $card_holder    = trim($_POST['card_holder'] ?? '');
    $card_expiry    = trim($_POST['card_expiry'] ?? '');
    $card_cvv       = trim($_POST['card_cvv'] ?? '');
    $easypaisa_num  = preg_replace('/\s+/', '', trim($_POST['easypaisa_num'] ?? ''));
    $jazzcash_num   = preg_replace('/\s+/', '', trim($_POST['jazzcash_num'] ?? ''));
    $bank_name      = trim($_POST['bank_name'] ?? '');
    $account_title  = trim($_POST['account_title'] ?? '');
    $account_number = trim($_POST['account_number'] ?? '');

    if ($seat_numbers === '') {
        $booking_error = 'Please select at least one available seat before confirming your booking.';
    } else {
        // Check if any of these seats were already booked for this route and date
        $check_stmt = $pdo->prepare(
            'SELECT seat_numbers FROM bookings WHERE route_id = :rid AND travel_date = :date AND status != "cancelled"'
        );
        $check_stmt->execute(['rid' => $route_id, 'date' => $travel_date]);
        $existingBookings = $check_stmt->fetchAll(PDO::FETCH_COLUMN);

        $requestedSeats = array_map('trim', explode(',', $seat_numbers));
        $conflict = false;

        foreach ($existingBookings as $eb) {
            if (!$eb) continue;
            $bookedList = array_map('trim', explode(',', $eb));
            foreach ($requestedSeats as $rs) {
                if (in_array($rs, $bookedList, true)) {
                    $conflict = true;
                    break 2;
                }
            }
        }

        if ($conflict) {
            $booking_error = 'Sorry! One or more of your selected seats (' . h($seat_numbers) . ') was just booked by another user. Please choose another seat.';
        } else {
            // Strict Payment Validation (Card 15 digits / CVV 3 digits OR Easypaisa 03XXXXXXXXX)
            $is_payment_valid = true;
            $masked_card = null;
            $clean_ep_number = null;

            if ($payment_method === 'Card') {
                if (!preg_match('/^\d{15}$/', $card_number)) {
                    $is_payment_valid = false;
                    $booking_error = 'Invalid Card Number. Must be exactly 15 numeric digits (no letters, spaces, or symbols).';
                } elseif (!preg_match('/^\d{3}$/', $card_cvv)) {
                    $is_payment_valid = false;
                    $booking_error = 'Invalid CVV. Must be exactly 3 numeric digits.';
                } elseif (!preg_match('/^(0[1-9]|1[0-2])\/([0-9]{2})$/', $card_expiry, $matches)) {
                    $is_payment_valid = false;
                    $booking_error = 'Invalid expiry format. Use MM/YY (e.g. 12/28).';
                } else {
                    $expMonth = (int)$matches[1];
                    $expYear  = 2000 + (int)$matches[2];
                    $curYear  = (int)date('Y');
                    $curMonth = (int)date('m');
                    if ($expYear < $curYear || ($expYear === $curYear && $expMonth < $curMonth)) {
                        $is_payment_valid = false;
                        $booking_error = 'Card has expired. Please use an active card.';
                    }
                }
                if ($is_payment_valid) {
                    $masked_card = 'Card (•••• ' . substr($card_number, -4) . ')';
                }
            } elseif ($payment_method === 'Easypaisa') {
                if (!preg_match('/^03\d{9}$/', $easypaisa_num)) {
                    $is_payment_valid = false;
                    $booking_error = 'Invalid Easypaisa number. Must be an 11-digit mobile number starting with 03 (e.g. 03001234567).';
                } else {
                    $clean_ep_number = $easypaisa_num;
                }
            } elseif ($payment_method === 'JazzCash') {
                if (!preg_match('/^03\d{9}$/', $jazzcash_num)) {
                    $is_payment_valid = false;
                    $booking_error = 'Invalid JazzCash number. Must be an 11-digit mobile number starting with 03 (e.g. 03001234567).';
                } else {
                    $clean_ep_number = $jazzcash_num;
                }
            } elseif ($payment_method === 'BankTransfer') {
                if ($bank_name === '' || $account_title === '' || $account_number === '') {
                    $is_payment_valid = false;
                    $booking_error = 'Bank Transfer requires Bank Name, Account Title, and IBAN / Account Number.';
                } elseif (strlen($account_number) < 10 || strlen($account_number) > 34) {
                    $is_payment_valid = false;
                    $booking_error = 'Invalid IBAN / Account Number. Must be between 10 and 34 characters.';
                }
            } else {
                $is_payment_valid = false;
                $booking_error = 'Invalid payment method selected.';
            }

            if ($is_payment_valid) {
                // Calculate accurate server-side total transport fare
                $rStmt = $pdo->prepare('SELECT * FROM routes WHERE id = :rid');
                $rStmt->execute(['rid' => $route_id]);
                $rInfo = $rStmt->fetch();

                $multiplier = 1.0;
                if ($travel_class === 'Business' && $rInfo['type'] === 'flight') $multiplier = 1.85;
                elseif ($travel_class === 'Business' && $rInfo['type'] === 'train') $multiplier = 1.45;
                elseif ($travel_class === 'AC Sleeper') $multiplier = 1.95;
                elseif ($travel_class === 'First Class') $multiplier = 2.4;

                $seatCount = count(array_filter(array_map('trim', explode(',', $seat_numbers))));
                if ($seatCount < 1) $seatCount = 1;

                $pricePerSeat = (float) $rInfo['price'] * $multiplier;
                if ($rInfo['type'] === 'flight' && $travel_date !== '') {
                    $today = new DateTime('today');
                    $travelDay = new DateTime($travel_date);
                    $daysUntil = (int) $today->diff($travelDay)->format('%r%a');
                    if ($daysUntil < 0) $daysUntil = 0;
                    if ($daysUntil <= 1) $pricePerSeat *= 1.50;
                    elseif ($daysUntil <= 3) $pricePerSeat *= 1.35;
                    elseif ($daysUntil <= 7) $pricePerSeat *= 1.20;
                }
                $base_booking_total = round($pricePerSeat * $seatCount, 2);

                // Server-side Guide Fee Lookup
                $guide_fee = 0.00;
                $guide_info = null;
                if ($guide_id > 0) {
                    $gStmt = $pdo->prepare('SELECT id, name, price, city FROM guides WHERE id = :gid AND status = "Available"');
                    $gStmt->execute(['gid' => $guide_id]);
                    $guide_info = $gStmt->fetch();
                    if ($guide_info) {
                        $guide_fee = (float) $guide_info['price'];
                    }
                }

                $calculated_total = $base_booking_total + $guide_fee;

                try {
                    $pdo->beginTransaction();

                    $stmt = $pdo->prepare(
                        'INSERT INTO bookings (user_id, route_id, travel_date, passengers, seat_numbers, travel_class, guide_id, guide_fee, total_price, payment_method, status)
                         VALUES (:uid, :rid, :date, :pax, :seats, :class, :gid, :gfee, :total, :pay_method, "confirmed")'
                    );
                    $stmt->execute([
                        'uid'        => $_SESSION['user_id'],
                        'rid'        => $route_id,
                        'date'       => $travel_date,
                        'pax'        => $passengers,
                        'seats'      => $seat_numbers,
                        'class'      => $travel_class,
                        'gid'        => $guide_info ? $guide_info['id'] : null,
                        'gfee'       => $guide_fee,
                        'total'      => $calculated_total,
                        'pay_method' => $payment_method,
                    ]);
                    $new_booking_id = $pdo->lastInsertId();

                    // Create Payment Record in payments table
                    require_once __DIR__ . '/api_config.php';
                    $txn_ref = generate_transaction_reference('WF-TR');
                    $payStmt = $pdo->prepare('
                        INSERT INTO payments (booking_id, booking_type, user_id, amount, base_amount, guide_fee, payment_method, transaction_reference, card_masked, easypaisa_number, account_reference, payment_status)
                        VALUES (:bid, "transport", :uid, :amt, :base, :gfee, :pm, :tref, :cmask, :epnum, :accref, "Successful")
                    ');
                    $account_ref = null;
                    if ($payment_method === 'BankTransfer') {
                        $account_ref = $bank_name . ' | ' . $account_title . ' | ' . $account_number;
                    }
                    $payStmt->execute([
                        'bid'    => $new_booking_id,
                        'uid'    => $_SESSION['user_id'],
                        'amt'    => $calculated_total,
                        'base'   => $base_booking_total,
                        'gfee'   => $guide_fee,
                        'pm'     => $payment_method,
                        'tref'   => $txn_ref,
                        'cmask'  => $masked_card,
                        'epnum'  => $clean_ep_number,
                        'accref' => $account_ref,
                    ]);

                    $pdo->commit();

                    // Fetch user email for sending the E-Ticket email
                    $uStmt = $pdo->prepare('SELECT name, email FROM users WHERE id = :uid');
                    $uStmt->execute(['uid' => $_SESSION['user_id']]);
                    $user = $uStmt->fetch();

                    if ($user && $rInfo) {
                        $protocol = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ? 'https://' : 'http://';
                        $host     = $_SERVER['HTTP_HOST'] ?? 'localhost';
                        $dirPath  = rtrim(dirname($_SERVER['PHP_SELF']), '/\\');
                        $ticket_url = $protocol . $host . $dirPath . '/ticket.php?id=' . $new_booking_id . '&type=transport';

                        $ref_code = "WF-" . strtoupper(substr($rInfo['type'], 0, 2)) . "-" . str_pad($new_booking_id, 6, '0', STR_PAD_LEFT);

                        // Send Confirmation Email via Symfony Mailer
                        require_once __DIR__ . '/includes/mailer.php';
                        $extraGuideText = $guide_info ? ' + Tour Guide (' . $guide_info['name'] . ' - Rs ' . number_format($guide_fee) . ')' : '';
                        $bookingDetails = [
                            'ref_code'          => $ref_code,
                            'type'              => ucfirst($rInfo['type']) . ' (' . $travel_class . ')' . $extraGuideText,
                            'title_or_route'    => $rInfo['from_city'] . ' → ' . $rInfo['to_city'],
                            'operator_or_venue' => $rInfo['operator'] . ' (Departs ' . $rInfo['departs'] . ')',
                            'date'              => $travel_date ?: 'Flexible / Today',
                            'seat_or_qty'       => 'Seat(s): ' . ($seat_numbers ?: 'Standard Coach') . ' (' . $passengers . ')',
                            'total_amount'      => $calculated_total,
                            'payment_method'    => $payment_method . ($masked_card ? ' (' . $masked_card . ')' : ($clean_ep_number ? ' (' . $clean_ep_number . ')' : '')),
                            'ticket_url'        => $ticket_url,
                        ];

                        $mailResult = sendBookingConfirmation($bookingDetails, $user['email'], $user['name']);
                        $guideMsg = $guide_info ? ' with Guide <strong>' . h($guide_info['name']) . '</strong>' : '';
                        
                        if ($mailResult['success']) {
                            $booking_message = 'Ticket' . $guideMsg . ' booked & paid successfully via <strong>' . h($payment_method) . '</strong> for Seat(s) <strong>' . h($seat_numbers) . '</strong> (Total: Rs ' . number_format($calculated_total) . ')! Txn Ref: <code>' . $txn_ref . '</code>. An E-Ticket has been sent to <strong>' . h($user['email']) . '</strong>. <a href="ticket.php?id=' . $new_booking_id . '&type=transport" class="btn" style="padding:6px 14px; font-size:12.5px; margin-left:8px; display:inline-block;">View &amp; Print E-Ticket &rarr;</a>';
                        } else {
                            $booking_message = 'Ticket' . $guideMsg . ' booked & paid successfully via <strong>' . h($payment_method) . '</strong> for Seat(s) <strong>' . h($seat_numbers) . '</strong> (Total: Rs ' . number_format($calculated_total) . ')! Txn Ref: <code>' . $txn_ref . '</code>. <a href="ticket.php?id=' . $new_booking_id . '&type=transport" class="btn" style="padding:6px 14px; font-size:12.5px; margin-left:8px; display:inline-block;">View &amp; Print E-Ticket &rarr;</a>';
                        }
                    }
                } catch (Exception $e) {
                    if ($pdo->inTransaction()) $pdo->rollBack();
                    $booking_error = 'Error completing booking: ' . $e->getMessage();
                }
            }
        }
    }
}

// Fetch routes matching query
$stmt = $pdo->prepare(
    'SELECT * FROM routes WHERE type = :type AND from_city = :from AND to_city = :to ORDER BY price ASC'
);
$stmt->execute(['type' => $type, 'from' => $from, 'to' => $to]);
$routes = $stmt->fetchAll();

// ── Flight dynamic pricing: surge multiplier based on days until travel ──
$flight_surge_mult = 1.0;
$flight_surge_label = '';
if ($type === 'flight' && $date !== '') {
    $today = new DateTime('today');
    $travelDay = new DateTime($date);
    $daysUntil = (int) $today->diff($travelDay)->format('%r%a');
    if ($daysUntil < 0) $daysUntil = 0; // past date treated as same-day

    if ($daysUntil <= 1) {
        $flight_surge_mult = 1.50;
        $flight_surge_label = 'Last-minute fare — 50% surge';
    } elseif ($daysUntil <= 3) {
        $flight_surge_mult = 1.35;
        $flight_surge_label = 'Short notice — 35% higher';
    } elseif ($daysUntil <= 7) {
        $flight_surge_mult = 1.20;
        $flight_surge_label = 'This week — 20% higher';
    } else {
        $flight_surge_mult = 1.0;
        $flight_surge_label = 'Advance booking — best price';
    }
}

if (!$routes) {
    $stmt = $pdo->prepare(
        "SELECT * FROM routes WHERE type = :type AND from_city = 'Generic' ORDER BY price ASC"
    );
    $stmt->execute(['type' => $type]);
    $routes = $stmt->fetchAll();
}

// Fetch all booked seats for these routes on this date
$route_ids = array_column($routes, 'id');
$booked_seats_by_route = [];

if (!empty($route_ids)) {
    $inPlaceholders = implode(',', array_fill(0, count($route_ids), '?'));
    $check_date = $date !== '' ? $date : date('Y-m-d');
    $b_stmt = $pdo->prepare(
        "SELECT route_id, seat_numbers FROM bookings WHERE route_id IN ($inPlaceholders) AND (travel_date = ? OR travel_date IS NULL)"
    );
    $params = array_merge($route_ids, [$check_date]);
    $b_stmt->execute($params);
    $allB = $b_stmt->fetchAll();

    foreach ($allB as $row) {
        $rid = $row['route_id'];
        if (!isset($booked_seats_by_route[$rid])) {
            $booked_seats_by_route[$rid] = [];
        }
        if (!empty($row['seat_numbers'])) {
            $seatsArr = array_map('trim', explode(',', $row['seat_numbers']));
            $booked_seats_by_route[$rid] = array_unique(array_merge($booked_seats_by_route[$rid], $seatsArr));
        }
    }
}

$full_nav = false;
$page_title = $valid_types[$type]['label'] . ' — Wayfare';
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title><?= h($page_title) ?></title>
<link rel="preconnect" href="https://fonts.googleapis.com">
<link href="https://fonts.googleapis.com/css2?family=Big+Shoulders+Display:wght@700;800;900&family=IBM+Plex+Sans:wght@400;500;600;700&display=swap" rel="stylesheet">
<link rel="stylesheet" href="style.css?v=<?= time() ?>">
</head>
<body>

<?php include __DIR__ . '/includes/header.php'; ?>

<section class="section">
  <div class="results-header-wrap">
    <a href="index.php" class="back-link">&larr; New Search</a>
    
    <div class="results-mode-tabs">
      <a href="results.php?type=bus&from=<?= urlencode($from) ?>&to=<?= urlencode($to) ?>&date=<?= urlencode($date) ?>&passengers=<?= urlencode($passengers_req) ?>" class="results-mode-tab <?= $type === 'bus' ? 'active' : '' ?>">
        🚌 Bus Routes
      </a>
      <a href="results.php?type=train&from=<?= urlencode($from) ?>&to=<?= urlencode($to) ?>&date=<?= urlencode($date) ?>&passengers=<?= urlencode($passengers_req) ?>" class="results-mode-tab <?= $type === 'train' ? 'active' : '' ?>">
        🚆 Trains
      </a>
      <a href="results.php?type=flight&from=<?= urlencode($from) ?>&to=<?= urlencode($to) ?>&date=<?= urlencode($date) ?>&passengers=<?= urlencode($passengers_req) ?>" class="results-mode-tab <?= $type === 'flight' ? 'active' : '' ?>">
        ✈️ Flights
      </a>
    </div>
  </div>

  <div class="section-head">
    <p class="eyebrow"><?= h($valid_types[$type]['label']) ?></p>
    <h2><?= h($valid_types[$type]['heading']) ?></h2>
    <p class="results-summary">
      <strong><?= h($from) ?> &rarr; <?= h($to) ?></strong>
      <?= $date ? ' &bull; ' . h($date) : ' &bull; Today / Any date' ?>
      &bull; <?= h($passengers_req) ?>
    </p>
  </div>

  <?php if ($booking_message): ?>
    <div class="alert-box alert-success"><?= $booking_message ?></div>
  <?php endif; ?>
  <?php if ($booking_error): ?>
    <div class="alert-box alert-error"><?= h($booking_error) ?></div>
  <?php endif; ?>

  <div class="results-grid-2">
    <?php foreach ($routes as $route): 
      $rid = (int) $route['id'];
      $bookedSeats = $booked_seats_by_route[$rid] ?? [];
      $seedOccupied = [
        'bus'    => ['F3', 'F4', 'M15', 'M22', 'M28'],
        'flight' => ['1B', '2C', '4A', '5E', '8C', '11D', '14F'],
        'train'  => ['B2-Lower', 'B5-Upper', 'E12', 'E18', 'FC2'],
      ];
      $occupiedList = array_unique(array_merge($bookedSeats, $seedOccupied[$type] ?? []));
      $basePrice = (float) $route['price'];
      $displayPrice = ($type === 'flight') ? round($basePrice * $flight_surge_mult) : $basePrice;
    ?>
      <div class="route-card" id="route-card-<?= $rid ?>" data-route-id="<?= $rid ?>" data-base-price="<?= $basePrice ?>" data-type="<?= $type ?>" data-surge-mult="<?= $flight_surge_mult ?>">
        <div class="route-card-header">
          <div class="route-info-left">
            <div class="route-top-meta">
              <span class="route-tag"><?= h(ucfirst($route['type'])) ?></span>
              <span class="route-time-badge">Departs <strong><?= h($route['departs']) ?></strong></span>
              <span class="route-dur-badge"><?= h($route['duration']) ?></span>
            </div>
            <div class="route-path"><?= h($route['operator']) ?></div>
            <div class="route-amenities">
              <span class="amenity-pill">📶 Free WiFi</span>
              <span class="amenity-pill">❄️ Air Conditioned</span>
              <span class="amenity-pill">⚡ USB Charging</span>
              <span class="amenity-pill">💺 Reclining Seats</span>
            </div>
          </div>

          <div class="route-price-right">
            <div class="route-price-box">
              <span class="price-from-label">Starting Fare</span>
              <strong class="route-price-display" id="price-display-<?= $rid ?>">Rs <?= number_format($displayPrice) ?></strong>
              <span class="price-tax-label">inclusive of all taxes</span>
            </div>
          </div>
        </div>

        <?php if ($type === 'flight' && $flight_surge_label): ?>
          <div class="flight-surge-badge <?= $flight_surge_mult > 1 ? 'surge-high' : 'surge-low' ?>">
            <?= h($flight_surge_label) ?>
          </div>
        <?php endif; ?>

        <form method="post" id="booking-form-<?= $rid ?>" class="route-form-body">
          <input type="hidden" name="route_id" value="<?= $rid ?>">
          <input type="hidden" name="travel_class" id="input-class-<?= $rid ?>" value="<?= $type === 'flight' ? 'Economy' : ($type === 'train' ? 'Economy' : 'Standard') ?>">
          <input type="hidden" name="seat_numbers" id="input-seats-<?= $rid ?>" value="">
          <input type="hidden" name="passengers" id="input-pax-<?= $rid ?>" value="1 passenger">

          <!-- Travel Class Options -->
          <?php if ($type === 'flight'): ?>
            <div class="class-selector-wrap">
              <span class="class-selector-label">Select Cabin Class</span>
              <div class="class-pills" data-route="<?= $rid ?>">
                <div class="class-pill active" data-class="Economy" data-mult="1.0" data-route="<?= $rid ?>">
                  <span class="class-name">Economy</span>
                  <span class="class-price">Rs <?= number_format($displayPrice) ?></span>
                </div>
                <div class="class-pill" data-class="Business" data-mult="1.85" data-route="<?= $rid ?>">
                  <span class="class-name">Business</span>
                  <span class="class-price">Rs <?= number_format(round($displayPrice * 1.85)) ?></span>
                </div>
              </div>
            </div>
          <?php elseif ($type === 'train'): ?>
            <div class="class-selector-wrap">
              <span class="class-selector-label">Select Travel Class</span>
              <div class="class-pills" data-route="<?= $rid ?>">
                <div class="class-pill active" data-class="Economy" data-mult="1.0" data-route="<?= $rid ?>">
                  <span class="class-name">Economy</span>
                  <span class="class-price">Rs <?= number_format($basePrice) ?></span>
                </div>
                <div class="class-pill" data-class="Business" data-mult="1.45" data-route="<?= $rid ?>">
                  <span class="class-name">Business</span>
                  <span class="class-price">Rs <?= number_format($basePrice * 1.45) ?></span>
                </div>
                <div class="class-pill" data-class="AC Sleeper" data-mult="1.95" data-route="<?= $rid ?>">
                  <span class="class-name">AC Sleeper</span>
                  <span class="class-price">Rs <?= number_format($basePrice * 1.95) ?></span>
                </div>
                <div class="class-pill" data-class="First Class" data-mult="2.4" data-route="<?= $rid ?>">
                  <span class="class-name">First Class</span>
                  <span class="class-price">Rs <?= number_format($basePrice * 2.4) ?></span>
                </div>
              </div>
            </div>
          <?php endif; ?>

          <button type="button" class="btn btn-toggle-seats" data-target="seat-map-<?= $rid ?>" style="width:100%; margin-bottom:10px;">
            Choose Seats &amp; View Layout &darr;
          </button>

          <!-- Collapsible Seat Selection Panel (flat — no card wrapper) -->
          <div class="seat-panel-flat hidden" id="seat-map-<?= $rid ?>">
            
            <div class="flat-divider"></div>

            <!-- Dynamic Seat Status Counters -->
            <div class="seat-status-bar">
              <span class="seat-count-badge seat-count-total">Total Seats: <strong id="total-count-<?= $rid ?>">0</strong></span>
              <span class="seat-count-badge seat-count-avail">Available: <strong id="avail-count-<?= $rid ?>">0</strong></span>
              <span class="seat-count-badge seat-count-occ">Occupied: <strong id="occ-count-<?= $rid ?>">0</strong></span>
            </div>

            <!-- Legend -->
            <div class="seat-legend">
              <?php if ($type === 'bus'): ?>
                <div class="legend-item"><span class="legend-dot female"></span> Female Section (Front)</div>
                <div class="legend-item"><span class="legend-dot male"></span> Male / General Section</div>
              <?php else: ?>
                <div class="legend-item"><span class="legend-dot available"></span> Available Seat</div>
              <?php endif; ?>
              <div class="legend-item"><span class="legend-dot selected"></span> Selected</div>
              <div class="legend-item"><span class="legend-dot occupied"></span> Occupied (Unavailable)</div>
            </div>

            <!-- Vehicle Cabin Grid Container -->
            <div class="cabin-vehicle-wrap" id="cabin-container-<?= $rid ?>">
              <div class="vehicle-front">
                <?= $type === 'bus' ? 'Front / Driver Side' : ($type === 'flight' ? 'Cockpit / Forward Cabin' : 'Locomotive / Forward Carriage') ?>
              </div>
              <div class="seat-grid-render" id="seat-grid-<?= $rid ?>"></div>
            </div>

            <div class="flat-divider"></div>

            <!-- Tour Guide Add-on -->
            <?php
              $dgStmt = $pdo->prepare('SELECT id, name, price, languages FROM guides WHERE city = :to_city AND status = "Available"');
              $dgStmt->execute(['to_city' => $route['to_city']]);
              $destGuides = $dgStmt->fetchAll();
            ?>
            <div class="flat-section">
              <div class="flat-section-header">
                <span class="flat-section-label" style="color:#166534;">🧭 Add Local Tour Guide in <?= h($route['to_city']) ?> (Optional)</span>
                <span class="flat-badge" style="background:#dcfce7; color:#15803d;">Local Companion</span>
              </div>
              <?php if (!empty($destGuides)): ?>
                <select name="guide_id" id="guide-sel-<?= $rid ?>" class="flat-select" onchange="updateGuideAddition(<?= $rid ?>)">
                  <option value="0" data-fee="0">No Tour Guide (Base transport only)</option>
                  <?php foreach ($destGuides as $dg): ?>
                    <option value="<?= (int)$dg['id'] ?>" data-fee="<?= (float)$dg['price'] ?>">
                      <?= h($dg['name']) ?> &bull; Rs <?= number_format($dg['price']) ?> / day (<?= h($dg['languages']) ?>)
                    </option>
                  <?php endforeach; ?>
                </select>
              <?php else: ?>
                <p class="flat-note" style="color:#15803d;">No specific guide stationed in <?= h($route['to_city']) ?> right now. <a href="guides.php" target="_blank" style="text-decoration:underline; font-weight:700; color:#166534;">Explore all guides</a>.</p>
                <input type="hidden" name="guide_id" value="0">
              <?php endif; ?>
            </div>

            <div class="flat-divider"></div>

            <!-- Pricing Breakdown -->
            <div class="flat-section">
              <div class="pricing-breakdown">
                <div class="pricing-row">
                  <span>Selected Seat(s):</span>
                  <strong id="selected-tags-<?= $rid ?>">None selected</strong>
                </div>
                <div class="pricing-row">
                  <span>Base Ticket Fare:</span>
                  <span id="base-fare-<?= $rid ?>" class="pricing-value">Rs 0</span>
                </div>
                <div class="pricing-row" style="color:#166534;">
                  <span>Tour Guide Fee:</span>
                  <span id="guide-fare-<?= $rid ?>" class="pricing-value">Rs 0</span>
                </div>
                <div class="pricing-row pricing-total">
                  <span>Total Amount:</span>
                  <span id="total-fare-<?= $rid ?>" class="pricing-total-value">Rs 0</span>
                </div>
              </div>
            </div>

            <div class="flat-divider"></div>

            <!-- Payment Method -->
            <div class="flat-section">
              <span class="flat-section-label">Select Payment Gateway</span>
              <div class="payment-options-grid">
                <label class="pay-option active" id="pay-opt-card-<?= $rid ?>">
                  <input type="radio" name="payment_method" value="Card" checked onchange="updatePayFields(<?= $rid ?>, 'card')">
                  <span>💳 Debit / Credit Card</span>
                </label>
                <label class="pay-option" id="pay-opt-ep-<?= $rid ?>">
                  <input type="radio" name="payment_method" value="Easypaisa" onchange="updatePayFields(<?= $rid ?>, 'easypaisa')">
                  <span>📱 Easypaisa</span>
                </label>
                <label class="pay-option" id="pay-opt-jc-<?= $rid ?>">
                  <input type="radio" name="payment_method" value="JazzCash" onchange="updatePayFields(<?= $rid ?>, 'jazzcash')">
                  <span>📲 JazzCash</span>
                </label>
                <label class="pay-option" id="pay-opt-bt-<?= $rid ?>">
                  <input type="radio" name="payment_method" value="BankTransfer" onchange="updatePayFields(<?= $rid ?>, 'bank')">
                  <span>🏦 Bank Transfer</span>
                </label>
              </div>

              <!-- Payment details sub-inputs -->
              <div id="pay-details-<?= $rid ?>">
                <div class="pay-field-card" id="field-card-<?= $rid ?>">
                  <div style="margin-bottom:8px;">
                    <label class="flat-input-label">Card Number (Exactly 15 digits)</label>
                    <input type="text" name="card_number" id="card-num-<?= $rid ?>" placeholder="123456789012345" maxlength="15" class="flat-input" oninput="this.value = this.value.replace(/[^0-9]/g, '')">
                  </div>
                  <div style="display:grid; grid-template-columns:1fr 1fr; gap:8px;">
                    <div>
                      <label class="flat-input-label">Expiry (MM/YY)</label>
                      <input type="text" name="card_expiry" id="card-exp-<?= $rid ?>" placeholder="MM/YY" maxlength="5" class="flat-input">
                    </div>
                    <div>
                      <label class="flat-input-label">CVV (3 digits)</label>
                      <input type="password" name="card_cvv" id="card-cvv-<?= $rid ?>" placeholder="123" maxlength="3" class="flat-input" oninput="this.value = this.value.replace(/[^0-9]/g, '')">
                    </div>
                  </div>
                </div>

                <div class="pay-field-wallet hidden" id="field-wallet-<?= $rid ?>" style="display:none;">
                  <label class="flat-input-label">Easypaisa Mobile Number</label>
                  <input type="text" name="easypaisa_num" id="ep-num-<?= $rid ?>" placeholder="03XXXXXXXXX" maxlength="11" class="flat-input" oninput="this.value = this.value.replace(/[^0-9]/g, '')">
                  <span class="flat-hint">Enter your 11-digit Easypaisa account mobile number (e.g. 03001234567).</span>
                </div>

                <div class="pay-field-jazzcash hidden" id="field-jazzcash-<?= $rid ?>" style="display:none;">
                  <label class="flat-input-label">JazzCash Mobile Number</label>
                  <input type="text" name="jazzcash_num" id="jc-num-<?= $rid ?>" placeholder="03XXXXXXXXX" maxlength="11" class="flat-input" oninput="this.value = this.value.replace(/[^0-9]/g, '')">
                  <span class="flat-hint">Enter your 11-digit JazzCash account mobile number (e.g. 03001234567).</span>
                </div>

                <div class="pay-field-bank hidden" id="field-bank-<?= $rid ?>" style="display:none;">
                  <div style="margin-bottom:8px;">
                    <label class="flat-input-label">Bank Name</label>
                    <input type="text" name="bank_name" id="bank-name-<?= $rid ?>" placeholder="e.g. HBL, Meezan, UBL" class="flat-input">
                  </div>
                  <div style="margin-bottom:8px;">
                    <label class="flat-input-label">Account Title</label>
                    <input type="text" name="account_title" id="bank-title-<?= $rid ?>" placeholder="Full name on bank account" class="flat-input">
                  </div>
                  <div>
                    <label class="flat-input-label">IBAN / Account Number</label>
                    <input type="text" name="account_number" id="bank-acc-<?= $rid ?>" placeholder="PK00XXXX0000000000000000" maxlength="34" class="flat-input">
                    <span class="flat-hint">Enter your IBAN (24 chars) or bank account number (10-34 chars).</span>
                  </div>
                </div>
              </div>
            </div>

            <!-- Cancellation Policy -->
            <div class="flat-policy-notice">
              <strong>Policy:</strong>
              <span><strong>30% Cancellation Fee:</strong> If you cancel this ticket, 30% of the total amount will be deducted and the remaining <strong>70% refund</strong> will be returned to your payment account.</span>
            </div>

            <button type="submit" class="btn btn-confirm-book" id="btn-book-<?= $rid ?>" style="width:100%; margin-top:14px;" disabled onclick="return validateTransportPayment(<?= $rid ?>)">
              Confirm &amp; Pay for Selected Seat(s)
            </button>
          </div>
        </form>
      </div>

    <?php endforeach; ?>

    <?php if (!$routes): ?>
      <div class="card" style="grid-column:1/-1; text-align:center; padding:48px 20px;">
        <h3>No direct routes found</h3>
        <p>Try searching for popular city pairs like <strong>Lahore &rarr; Islamabad</strong>, <strong>Lahore &rarr; Karachi</strong>, or <strong>Islamabad &rarr; Peshawar</strong>.</p>
        <a href="index.php" class="btn" style="margin-top:16px;">Back to search</a>
      </div>
    <?php endif; ?>
  </div>
</section>

<?php include __DIR__ . '/includes/footer_simple.php'; ?>

<!-- Data script for seat configuration -->
<script>
const FLIGHT_SURGE_MULT = <?= $flight_surge_mult ?>;
const ROUTE_DATA = <?= json_encode(array_map(function($r) use ($booked_seats_by_route, $seedOccupied, $type, $flight_surge_mult) {
    $rid = (int) $r['id'];
    $booked = $booked_seats_by_route[$rid] ?? [];
    $allOcc = array_unique(array_merge($booked, $seedOccupied[$type] ?? []));
    $price = (float) $r['price'];
    // Apply surge to base price for flights
    if ($type === 'flight') {
        $price = round($price * $flight_surge_mult);
    }
    return [
        'id' => $rid,
        'type' => $r['type'],
        'price' => $price,
        'occupied' => array_values($allOcc),
    ];
}, $routes)) ?>;

document.addEventListener("DOMContentLoaded", () => {
  // Toggle Seat Selection Drawer
  document.querySelectorAll(".btn-toggle-seats").forEach(btn => {
    btn.addEventListener("click", () => {
      const targetId = btn.getAttribute("data-target");
      const drawer = document.getElementById(targetId);
      if (!drawer) return;
      const isHidden = drawer.classList.contains("hidden");
      drawer.classList.toggle("hidden", !isHidden);
      btn.innerHTML = isHidden ? "Close Seat Layout &uarr;" : "Choose Seats &amp; View Layout &darr;";
    });
  });

  // Seat Generation and State Management
  const selectedSeatsMap = {};

  ROUTE_DATA.forEach(route => {
    const rid = route.id;
    selectedSeatsMap[rid] = new Set();
    let currentClass = route.type === 'flight' ? 'Economy' : (route.type === 'train' ? 'Economy' : 'Standard');
    let classMultiplier = 1.0;

    // Handle Class Pills
    const card = document.getElementById(`route-card-${rid}`);
    const classPills = card.querySelectorAll(`.class-pill[data-route="${rid}"]`);
    classPills.forEach(pill => {
      pill.addEventListener("click", () => {
        classPills.forEach(p => p.classList.remove("active"));
        pill.classList.add("active");
        currentClass = pill.getAttribute("data-class");
        classMultiplier = parseFloat(pill.getAttribute("data-mult")) || 1.0;

        document.getElementById(`input-class-${rid}`).value = currentClass;
        const classPrice = Math.round(route.price * classMultiplier);
        document.getElementById(`price-display-${rid}`).innerText = `Rs ${classPrice.toLocaleString()}`;

        selectedSeatsMap[rid].clear();
        renderSeats(route, currentClass, classMultiplier);
        updateSummary(route, classMultiplier);
      });
    });

    renderSeats(route, currentClass, classMultiplier);
  });

  function renderSeats(route, activeClass, multiplier) {
    const rid = route.id;
    const grid = document.getElementById(`seat-grid-${rid}`);
    if (!grid) return;
    grid.innerHTML = "";

    const occupiedSet = new Set(route.occupied);
    const selectedSet = selectedSeatsMap[rid];

    let totalSeats = 0;
    let occupiedSeats = 0;

    if (route.type === "bus") {
      // BUS LAYOUT (No emojis)
      const femaleBanner = document.createElement("div");
      femaleBanner.className = "section-divider-banner section-divider-female";
      femaleBanner.innerText = "Female Passenger Section (Front Rows 1–3)";
      grid.appendChild(femaleBanner);

      for (let r = 1; r <= 3; r++) {
        const rowDiv = document.createElement("div");
        rowDiv.className = "seat-row";
        
        ['A', 'B'].forEach((col, idx) => {
          const num = (r - 1) * 4 + (idx + 1);
          const seatId = `F${num}`;
          totalSeats++;
          if (occupiedSet.has(seatId)) occupiedSeats++;
          rowDiv.appendChild(createSeatBtn(seatId, "female", occupiedSet.has(seatId), selectedSet.has(seatId), rid, route, multiplier));
        });

        const aisle = document.createElement("div");
        aisle.className = "seat-aisle";
        aisle.innerText = `R${r}`;
        rowDiv.appendChild(aisle);

        ['C', 'D'].forEach((col, idx) => {
          const num = (r - 1) * 4 + (idx + 3);
          const seatId = `F${num}`;
          totalSeats++;
          if (occupiedSet.has(seatId)) occupiedSeats++;
          rowDiv.appendChild(createSeatBtn(seatId, "female", occupiedSet.has(seatId), selectedSet.has(seatId), rid, route, multiplier));
        });

        grid.appendChild(rowDiv);
      }

      const maleBanner = document.createElement("div");
      maleBanner.className = "section-divider-banner section-divider-male";
      maleBanner.innerText = "Male / General Section (Rows 4–10)";
      grid.appendChild(maleBanner);

      for (let r = 4; r <= 10; r++) {
        const rowDiv = document.createElement("div");
        rowDiv.className = "seat-row";

        ['A', 'B'].forEach((col, idx) => {
          const num = (r - 1) * 4 + (idx + 1);
          const seatId = `M${num}`;
          totalSeats++;
          if (occupiedSet.has(seatId)) occupiedSeats++;
          rowDiv.appendChild(createSeatBtn(seatId, "male", occupiedSet.has(seatId), selectedSet.has(seatId), rid, route, multiplier));
        });

        const aisle = document.createElement("div");
        aisle.className = "seat-aisle";
        aisle.innerText = `R${r}`;
        rowDiv.appendChild(aisle);

        ['C', 'D'].forEach((col, idx) => {
          const num = (r - 1) * 4 + (idx + 3);
          const seatId = `M${num}`;
          totalSeats++;
          if (occupiedSet.has(seatId)) occupiedSeats++;
          rowDiv.appendChild(createSeatBtn(seatId, "male", occupiedSet.has(seatId), selectedSet.has(seatId), rid, route, multiplier));
        });

        grid.appendChild(rowDiv);
      }

    } else if (route.type === "flight") {
      // FLIGHT LAYOUT (No emojis)
      if (activeClass === "Business") {
        const classBanner = document.createElement("div");
        classBanner.className = "section-divider-banner section-divider-class";
        classBanner.innerText = "Business Class Cabin (Spacious 2x2 Seating)";
        grid.appendChild(classBanner);

        for (let r = 1; r <= 3; r++) {
          const rowDiv = document.createElement("div");
          rowDiv.className = "seat-row";
          ['A', 'C'].forEach(col => {
            const seatId = `${r}${col}`;
            totalSeats++;
            if (occupiedSet.has(seatId)) occupiedSeats++;
            rowDiv.appendChild(createSeatBtn(seatId, "biz", occupiedSet.has(seatId), selectedSet.has(seatId), rid, route, multiplier));
          });
          const aisle = document.createElement("div");
          aisle.className = "seat-aisle";
          aisle.innerText = `R${r}`;
          rowDiv.appendChild(aisle);
          ['D', 'F'].forEach(col => {
            const seatId = `${r}${col}`;
            totalSeats++;
            if (occupiedSet.has(seatId)) occupiedSeats++;
            rowDiv.appendChild(createSeatBtn(seatId, "biz", occupiedSet.has(seatId), selectedSet.has(seatId), rid, route, multiplier));
          });
          grid.appendChild(rowDiv);
        }
      } else {
        const classBanner = document.createElement("div");
        classBanner.className = "section-divider-banner section-divider-class";
        classBanner.innerText = "Economy Class Cabin (3x3 Standard Seating)";
        grid.appendChild(classBanner);

        for (let r = 4; r <= 10; r++) {
          const rowDiv = document.createElement("div");
          rowDiv.className = "seat-row";
          ['A', 'B', 'C'].forEach(col => {
            const seatId = `${r}${col}`;
            totalSeats++;
            if (occupiedSet.has(seatId)) occupiedSeats++;
            rowDiv.appendChild(createSeatBtn(seatId, "econ", occupiedSet.has(seatId), selectedSet.has(seatId), rid, route, multiplier));
          });
          const aisle = document.createElement("div");
          aisle.className = "seat-aisle";
          aisle.innerText = `R${r}`;
          rowDiv.appendChild(aisle);
          ['D', 'E', 'F'].forEach(col => {
            const seatId = `${r}${col}`;
            totalSeats++;
            if (occupiedSet.has(seatId)) occupiedSeats++;
            rowDiv.appendChild(createSeatBtn(seatId, "econ", occupiedSet.has(seatId), selectedSet.has(seatId), rid, route, multiplier));
          });
          grid.appendChild(rowDiv);
        }
      }

    } else if (route.type === "train") {
      // TRAIN LAYOUT (No emojis)
      if (activeClass === "AC Sleeper") {
        const classBanner = document.createElement("div");
        classBanner.className = "section-divider-banner section-divider-class";
        classBanner.innerText = "AC Sleeper Berths (Upper / Lower)";
        grid.appendChild(classBanner);

        for (let b = 1; b <= 6; b++) {
          const rowDiv = document.createElement("div");
          rowDiv.className = "seat-row";
          const lower = `B${b}-Lower`;
          const upper = `B${b}-Upper`;
          [lower, upper].forEach(seatId => {
            totalSeats++;
            if (occupiedSet.has(seatId)) occupiedSeats++;
            rowDiv.appendChild(createSeatBtn(seatId, "sleeper", occupiedSet.has(seatId), selectedSet.has(seatId), rid, route, multiplier));
          });
          grid.appendChild(rowDiv);
        }
      } else if (activeClass === "First Class") {
        const classBanner = document.createElement("div");
        classBanner.className = "section-divider-banner section-divider-class";
        classBanner.innerText = "First Class Luxury Coupes";
        grid.appendChild(classBanner);

        for (let c = 1; c <= 4; c++) {
          const rowDiv = document.createElement("div");
          rowDiv.className = "seat-row";
          [`FC${c}A`, `FC${c}B`].forEach(seatId => {
            totalSeats++;
            if (occupiedSet.has(seatId)) occupiedSeats++;
            rowDiv.appendChild(createSeatBtn(seatId, "first", occupiedSet.has(seatId), selectedSet.has(seatId), rid, route, multiplier));
          });
          grid.appendChild(rowDiv);
        }
      } else if (activeClass === "Business") {
        const classBanner = document.createElement("div");
        classBanner.className = "section-divider-banner section-divider-class";
        classBanner.innerText = "Business Executive Train Coach (2x2)";
        grid.appendChild(classBanner);

        for (let r = 1; r <= 6; r++) {
          const rowDiv = document.createElement("div");
          rowDiv.className = "seat-row";
          ['A', 'B'].forEach((col, i) => {
            const seatId = `BZ${(r-1)*4 + i + 1}`;
            totalSeats++;
            if (occupiedSet.has(seatId)) occupiedSeats++;
            rowDiv.appendChild(createSeatBtn(seatId, "train-biz", occupiedSet.has(seatId), selectedSet.has(seatId), rid, route, multiplier));
          });
          const aisle = document.createElement("div");
          aisle.className = "seat-aisle";
          aisle.innerText = `R${r}`;
          rowDiv.appendChild(aisle);
          ['C', 'D'].forEach((col, i) => {
            const seatId = `BZ${(r-1)*4 + i + 3}`;
            totalSeats++;
            if (occupiedSet.has(seatId)) occupiedSeats++;
            rowDiv.appendChild(createSeatBtn(seatId, "train-biz", occupiedSet.has(seatId), selectedSet.has(seatId), rid, route, multiplier));
          });
          grid.appendChild(rowDiv);
        }
      } else {
        const classBanner = document.createElement("div");
        classBanner.className = "section-divider-banner section-divider-class";
        classBanner.innerText = "Standard Economy Coach (2x3 Seating)";
        grid.appendChild(classBanner);

        for (let r = 1; r <= 6; r++) {
          const rowDiv = document.createElement("div");
          rowDiv.className = "seat-row";
          ['A', 'B'].forEach((col, i) => {
            const seatId = `E${(r-1)*5 + i + 1}`;
            totalSeats++;
            if (occupiedSet.has(seatId)) occupiedSeats++;
            rowDiv.appendChild(createSeatBtn(seatId, "econ", occupiedSet.has(seatId), selectedSet.has(seatId), rid, route, multiplier));
          });
          const aisle = document.createElement("div");
          aisle.className = "seat-aisle";
          aisle.innerText = `R${r}`;
          rowDiv.appendChild(aisle);
          ['C', 'D', 'E'].forEach((col, i) => {
            const seatId = `E${(r-1)*5 + i + 3}`;
            totalSeats++;
            if (occupiedSet.has(seatId)) occupiedSeats++;
            rowDiv.appendChild(createSeatBtn(seatId, "econ", occupiedSet.has(seatId), selectedSet.has(seatId), rid, route, multiplier));
          });
          grid.appendChild(rowDiv);
        }
      }
    }

    // Update Live Count Badges
    const availSeats = totalSeats - occupiedSeats;
    document.getElementById(`total-count-${rid}`).innerText = totalSeats;
    document.getElementById(`avail-count-${rid}`).innerText = availSeats;
    document.getElementById(`occ-count-${rid}`).innerText = occupiedSeats;

    updateSummary(route, multiplier);
  }

  window.updateGuideAddition = function(rid) {
    const route = ROUTE_DATA.find(r => r.id === rid);
    if (!route) return;
    const card = document.getElementById(`route-card-${rid}`);
    const activePill = card ? card.querySelector(".class-pill.active") : null;
    const multiplier = activePill ? parseFloat(activePill.getAttribute("data-mult")) : 1.0;
    updateSummary(route, multiplier);
  };

  window.updatePayFields = function(rid, mode) {
    const cardF = document.getElementById(`field-card-${rid}`);
    const walletF = document.getElementById(`field-wallet-${rid}`);
    const jcF = document.getElementById(`field-jazzcash-${rid}`);
    const bankF = document.getElementById(`field-bank-${rid}`);
    const optCard = document.getElementById(`pay-opt-card-${rid}`);
    const optEp = document.getElementById(`pay-opt-ep-${rid}`);
    const optJc = document.getElementById(`pay-opt-jc-${rid}`);
    const optBt = document.getElementById(`pay-opt-bt-${rid}`);

    // Reset all
    [optCard, optEp, optJc, optBt].forEach(el => { if (el) { el.style.borderColor = '#e2e8f0'; el.classList.remove('active'); } });
    [cardF, walletF, jcF, bankF].forEach(el => { if (el) el.style.display = 'none'; });

    if (mode === 'card') {
      if (optCard) { optCard.style.borderColor = 'var(--primary)'; optCard.classList.add('active'); }
      if (cardF) cardF.style.display = 'block';
    } else if (mode === 'easypaisa') {
      if (optEp) { optEp.style.borderColor = 'var(--primary)'; optEp.classList.add('active'); }
      if (walletF) walletF.style.display = 'block';
    } else if (mode === 'jazzcash') {
      if (optJc) { optJc.style.borderColor = 'var(--primary)'; optJc.classList.add('active'); }
      if (jcF) jcF.style.display = 'block';
    } else if (mode === 'bank') {
      if (optBt) { optBt.style.borderColor = 'var(--primary)'; optBt.classList.add('active'); }
      if (bankF) bankF.style.display = 'block';
    }
  };

  window.validateTransportPayment = function(rid) {
    const form = document.getElementById(`book-form-${rid}`);
    if (!form) return true;
    const methodInp = form.querySelector('input[name="payment_method"]:checked');
    const method = methodInp ? methodInp.value : 'Card';

    if (method === 'Card') {
      const cardNum = (document.getElementById(`card-num-${rid}`)?.value || '').replace(/\s+/g, '');
      const cardExp = (document.getElementById(`card-exp-${rid}`)?.value || '').trim();
      const cardCvv = (document.getElementById(`card-cvv-${rid}`)?.value || '').trim();

      if (!/^\d{15}$/.test(cardNum)) {
        alert('Invalid Card Number! Card number must be exactly 15 numeric digits (no letters, spaces, or symbols).');
        return false;
      }
      if (!/^\d{3}$/.test(cardCvv)) {
        alert('Invalid CVV! CVV must be exactly 3 numeric digits.');
        return false;
      }
      if (!/^(0[1-9]|1[0-2])\/\d{2}$/.test(cardExp)) {
        alert('Invalid Expiry Date! Please enter MM/YY format (e.g. 12/28).');
        return false;
      }
    } else if (method === 'Easypaisa') {
      const epNum = (document.getElementById(`ep-num-${rid}`)?.value || '').trim();
      if (!/^03\d{9}$/.test(epNum)) {
        alert('Invalid Easypaisa Number! Must be an 11-digit Pakistani mobile number starting with 03 (e.g. 03001234567).');
        return false;
      }
    } else if (method === 'JazzCash') {
      const jcNum = (document.getElementById(`jc-num-${rid}`)?.value || '').trim();
      if (!/^03\d{9}$/.test(jcNum)) {
        alert('Invalid JazzCash Number! Must be an 11-digit Pakistani mobile number starting with 03 (e.g. 03001234567).');
        return false;
      }
    } else if (method === 'BankTransfer') {
      const bankName = (document.getElementById(`bank-name-${rid}`)?.value || '').trim();
      const bankTitle = (document.getElementById(`bank-title-${rid}`)?.value || '').trim();
      const bankAcc = (document.getElementById(`bank-acc-${rid}`)?.value || '').trim();
      if (!bankName || !bankTitle || !bankAcc) {
        alert('Bank Transfer requires Bank Name, Account Title, and IBAN / Account Number.');
        return false;
      }
      if (bankAcc.length < 10 || bankAcc.length > 34) {
        alert('Invalid IBAN / Account Number. Must be between 10 and 34 characters.');
        return false;
      }
    }
    return true;
  };

  function createSeatBtn(seatId, category, isOccupied, isSelected, rid, route, multiplier) {
    const btn = document.createElement("button");
    btn.type = "button";
    btn.className = `seat-btn ${category === 'female' ? 'seat-female' : (category === 'male' ? 'seat-male' : '')} ${isSelected ? 'selected' : ''} ${isOccupied ? 'occupied' : ''}`;
    btn.disabled = isOccupied;
    btn.setAttribute("data-seat", seatId);
    btn.title = isOccupied ? `Seat ${seatId} is Occupied` : `Select Seat ${seatId}`;

    const labelSpan = document.createElement("span");
    labelSpan.className = "seat-label";
    labelSpan.innerText = seatId;
    btn.appendChild(labelSpan);

    if (category === "female") {
      const gSpan = document.createElement("span");
      gSpan.className = "seat-sub seat-gender-tag";
      gSpan.innerText = "F";
      btn.appendChild(gSpan);
    } else if (category === "male") {
      const gSpan = document.createElement("span");
      gSpan.className = "seat-sub seat-gender-tag";
      gSpan.innerText = "M";
      btn.appendChild(gSpan);
    }

    if (!isOccupied) {
      btn.addEventListener("click", () => {
        const selSet = selectedSeatsMap[rid];
        if (selSet.has(seatId)) {
          selSet.delete(seatId);
          btn.classList.remove("selected");
        } else {
          selSet.add(seatId);
          btn.classList.add("selected");
        }
        updateSummary(route, multiplier);
      });
    }

    return btn;
  }

  function updateSummary(route, multiplier) {
    const rid = route.id;
    const selSet = selectedSeatsMap[rid];
    const tagsDiv = document.getElementById(`selected-tags-${rid}`);
    const baseFareDiv = document.getElementById(`base-fare-${rid}`);
    const guideFareDiv = document.getElementById(`guide-fare-${rid}`);
    const totalFareDiv = document.getElementById(`total-fare-${rid}`);
    const inputSeats = document.getElementById(`input-seats-${rid}`);
    const inputPax = document.getElementById(`input-pax-${rid}`);
    const confirmBtn = document.getElementById(`btn-book-${rid}`);

    // Get selected guide fee
    const guideSelect = document.getElementById(`guide-sel-${rid}`);
    let guideFee = 0;
    if (guideSelect && guideSelect.value !== "0") {
      const opt = guideSelect.options[guideSelect.selectedIndex];
      guideFee = opt ? (parseFloat(opt.getAttribute("data-fee")) || 0) : 0;
    }

    if (selSet.size === 0) {
      if (tagsDiv) tagsDiv.innerHTML = `<span style="font-size:13px; color:var(--gray);">None selected</span>`;
      if (baseFareDiv) baseFareDiv.innerText = "Rs 0";
      if (guideFareDiv) guideFareDiv.innerText = `Rs ${guideFee.toLocaleString()}`;
      if (totalFareDiv) totalFareDiv.innerText = `Rs ${guideFee.toLocaleString()}`;
      if (inputSeats) inputSeats.value = "";
      if (inputPax) inputPax.value = "1 passenger";
      if (confirmBtn) {
        confirmBtn.disabled = true;
        confirmBtn.innerText = "Select at least 1 seat";
      }
    } else {
      const seatsArr = Array.from(selSet);
      if (tagsDiv) tagsDiv.innerHTML = seatsArr.map(s => `<span class="selected-seat-tag">${s}</span>`).join("");
      const singlePrice = Math.round(route.price * multiplier);
      const baseFare = singlePrice * seatsArr.length;
      const totalFare = baseFare + guideFee;

      if (baseFareDiv) baseFareDiv.innerText = `Rs ${baseFare.toLocaleString()}`;
      if (guideFareDiv) guideFareDiv.innerText = `Rs ${guideFee.toLocaleString()}`;
      if (totalFareDiv) totalFareDiv.innerText = `Rs ${totalFare.toLocaleString()}`;
      if (inputSeats) inputSeats.value = seatsArr.join(", ");
      if (inputPax) inputPax.value = `${seatsArr.length} passenger${seatsArr.length > 1 ? 's' : ''}`;
      if (confirmBtn) {
        confirmBtn.disabled = false;
        confirmBtn.innerText = `Confirm & Pay Rs ${totalFare.toLocaleString()}`;
      }
    }
  }
});
</script>
</body>
</html>
