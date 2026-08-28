<?php
require_once __DIR__ . '/config.php';

$booking_error   = '';
$booking_success = '';

// Handle Event Ticket Booking POST
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'book_event_ticket') {
    if (!is_logged_in()) {
        $_SESSION['redirect_after_login'] = 'events.php';
        header('Location: signin.php');
        exit;
    }

    $event_id  = (int) ($_POST['event_id'] ?? 0);
    $ticket_id = (int) ($_POST['ticket_id'] ?? 0);
    $quantity  = max(1, min(10, (int) ($_POST['quantity'] ?? 1)));

    try {
        // Server-side validation
        if ($ticket_id <= 0 || $quantity <= 0) {
            throw new Exception('Please select a valid ticket type and quantity.');
        }

        // Fetch ticket details & check live availability
        $tStmt = $pdo->prepare(
            'SELECT et.*, e.title AS event_title, e.event_date, e.event_time, e.venue, e.city 
             FROM event_tickets et 
             JOIN events e ON et.event_id = e.id 
             WHERE et.id = :tid AND et.event_id = :eid'
        );
        $tStmt->execute(['tid' => $ticket_id, 'eid' => $event_id]);
        $ticket = $tStmt->fetch();

        if (!$ticket) {
            throw new Exception('The selected ticket tier does not exist.');
        }

        if ($ticket['available_quantity'] < $quantity) {
            throw new Exception('Sorry! Only ' . $ticket['available_quantity'] . ' ticket(s) are remaining for ' . $ticket['ticket_type'] . '.');
        }

        // Payment details & validation
        $payment_method = trim($_POST['payment_method'] ?? 'Card');
        $card_number    = preg_replace('/\s+/', '', trim($_POST['card_number'] ?? ''));
        $card_expiry    = trim($_POST['card_expiry'] ?? '');
        $card_cvv       = trim($_POST['card_cvv'] ?? '');
        $easypaisa_num  = preg_replace('/\s+/', '', trim($_POST['easypaisa_num'] ?? ''));
        $jazzcash_num   = preg_replace('/\s+/', '', trim($_POST['jazzcash_num'] ?? ''));
        $bank_name      = trim($_POST['bank_name'] ?? '');
        $account_title  = trim($_POST['account_title'] ?? '');
        $account_number = trim($_POST['account_number'] ?? '');

        $masked_card = null;
        $clean_ep_number = null;

        if ($payment_method === 'Card') {
            if (!preg_match('/^\d{15}$/', $card_number)) {
                throw new Exception('Invalid Card Number! Must be exactly 15 numeric digits (no letters or spaces).');
            }
            if (!preg_match('/^\d{3}$/', $card_cvv)) {
                throw new Exception('Invalid CVV! Must be exactly 3 numeric digits.');
            }
            if (!preg_match('/^(0[1-9]|1[0-2])\/([0-9]{2})$/', $card_expiry, $matches)) {
                throw new Exception('Invalid card expiry format. Use MM/YY (e.g. 12/28).');
            }
            $expMonth = (int)$matches[1];
            $expYear  = 2000 + (int)$matches[2];
            $curYear  = (int)date('Y');
            $curMonth = (int)date('m');
            if ($expYear < $curYear || ($expYear === $curYear && $expMonth < $curMonth)) {
                throw new Exception('Card has expired. Please use an active card.');
            }
            $masked_card = 'Card (•••• ' . substr($card_number, -4) . ')';
        } elseif ($payment_method === 'Easypaisa') {
            if (!preg_match('/^03\d{9}$/', $easypaisa_num)) {
                throw new Exception('Invalid Easypaisa mobile number. Must be an 11-digit Pakistani mobile number (e.g. 03001234567).');
            }
            $clean_ep_number = $easypaisa_num;
        } elseif ($payment_method === 'JazzCash') {
            if (!preg_match('/^03\d{9}$/', $jazzcash_num)) {
                throw new Exception('Invalid JazzCash mobile number. Must be an 11-digit Pakistani mobile number (e.g. 03001234567).');
            }
            $clean_ep_number = $jazzcash_num;
        } elseif ($payment_method === 'BankTransfer') {
            if ($bank_name === '' || $account_title === '' || $account_number === '') {
                throw new Exception('Bank Transfer requires Bank Name, Account Title, and IBAN / Account Number.');
            }
            if (strlen($account_number) < 10 || strlen($account_number) > 34) {
                throw new Exception('Invalid IBAN / Account Number. Must be between 10 and 34 characters.');
            }
        } else {
            throw new Exception('Invalid payment method selected.');
        }

        $pdo->beginTransaction();

        $total_price    = (float)$ticket['price'] * $quantity;
        $booking_code   = 'WF-EVT-' . strtoupper(bin2hex(random_bytes(4)));

        // Insert into event_bookings
        $bStmt = $pdo->prepare(
            'INSERT INTO event_bookings (user_id, event_id, ticket_id, quantity, total_price, payment_method, status, booking_code)
             VALUES (:uid, :eid, :tid, :qty, :price, :pay_method, "confirmed", :code)'
        );
        $bStmt->execute([
            'uid'        => $_SESSION['user_id'],
            'eid'        => $event_id,
            'tid'        => $ticket_id,
            'qty'        => $quantity,
            'price'      => $total_price,
            'pay_method' => $payment_method,
            'code'       => $booking_code,
        ]);

        $new_event_booking_id = $pdo->lastInsertId();

        // Decrement available_quantity
        $uStmt = $pdo->prepare(
            'UPDATE event_tickets SET available_quantity = available_quantity - :qty WHERE id = :tid'
        );
        $uStmt->execute(['qty' => $quantity, 'tid' => $ticket_id]);

        // Insert transaction record into payments table
        require_once __DIR__ . '/api_config.php';
        $txn_ref = generate_transaction_reference('WF-EVT');
        $payStmt = $pdo->prepare('
            INSERT INTO payments (booking_id, booking_type, user_id, amount, base_amount, guide_fee, payment_method, transaction_reference, card_masked, easypaisa_number, account_reference, payment_status)
            VALUES (:bid, "event", :uid, :amt, :base, 0.00, :pm, :tref, :cmask, :epnum, :accref, "Successful")
        ');
        $account_ref = null;
        if ($payment_method === 'BankTransfer') {
            $account_ref = $bank_name . ' | ' . $account_title . ' | ' . $account_number;
        }
        $payStmt->execute([
            'bid'    => $new_event_booking_id,
            'uid'    => $_SESSION['user_id'],
            'amt'    => $total_price,
            'base'   => $total_price,
            'pm'     => $payment_method,
            'tref'   => $txn_ref,
            'cmask'  => $masked_card,
            'epnum'  => $clean_ep_number,
            'accref' => $account_ref,
        ]);

        $pdo->commit();

        // Fetch user email for sending digital pass email
        $uStmt = $pdo->prepare('SELECT name, email FROM users WHERE id = :uid');
        $uStmt->execute(['uid' => $_SESSION['user_id']]);
        $user = $uStmt->fetch();

        if ($user) {
            $protocol = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ? 'https://' : 'http://';
            $host     = $_SERVER['HTTP_HOST'] ?? 'localhost';
            $dirPath  = rtrim(dirname($_SERVER['PHP_SELF']), '/\\');
            $ticket_url = $protocol . $host . $dirPath . '/ticket.php?id=' . $new_event_booking_id . '&type=event';

            // Send Confirmation Email via Symfony Mailer
            require_once __DIR__ . '/includes/mailer.php';
            $bookingDetails = [
                'ref_code'          => $booking_code,
                'type'              => 'Event Pass (' . $ticket['ticket_type'] . ')',
                'title_or_route'    => $ticket['event_title'],
                'operator_or_venue' => $ticket['venue'] . ', ' . $ticket['city'],
                'date'              => date('M j, Y', strtotime($ticket['event_date'])) . ' (' . $ticket['event_time'] . ')',
                'seat_or_qty'       => $quantity . ' Pass' . ($quantity > 1 ? 'es' : '') . ' (' . $ticket['ticket_type'] . ')',
                'total_amount'      => $total_price,
                'payment_method'    => $payment_method . ($masked_card ? ' (' . $masked_card . ')' : ($clean_ep_number ? ' (' . $clean_ep_number . ')' : '')),
                'ticket_url'        => $ticket_url,
            ];

            $mailResult = sendBookingConfirmation($bookingDetails, $user['email'], $user['name']);
            if ($mailResult['success']) {
                $booking_success = 'Successfully booked & paid ' . $quantity . 'x ' . h($ticket['ticket_type']) . ' ticket(s) via <strong>' . h($payment_method) . '</strong> for <strong>' . h($ticket['event_title']) . '</strong>! (Pass Code: <code>' . $booking_code . '</code>, Txn Ref: <code>' . $txn_ref . '</code>). An E-Ticket confirmation has been sent to <strong>' . h($user['email']) . '</strong>. <a href="ticket.php?id=' . $new_event_booking_id . '&type=event" class="btn" style="padding:6px 14px; font-size:12.5px; margin-left:8px; display:inline-block;">View &amp; Print E-Ticket &rarr;</a>';
            } else {
                $booking_success = 'Successfully booked & paid ' . $quantity . 'x ' . h($ticket['ticket_type']) . ' ticket(s) via <strong>' . h($payment_method) . '</strong> for <strong>' . h($ticket['event_title']) . '</strong>! (Pass Code: <code>' . $booking_code . '</code>, Txn Ref: <code>' . $txn_ref . '</code>). <a href="ticket.php?id=' . $new_event_booking_id . '&type=event" class="btn" style="padding:6px 14px; font-size:12.5px; margin-left:8px; display:inline-block;">View &amp; Print E-Ticket &rarr;</a>';
            }
        }
    } catch (Exception $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        $booking_error = $e->getMessage();
    }
}

// Filters: Category & Search
$selected_category = trim($_GET['category'] ?? 'All');
$search_query      = trim($_GET['search'] ?? '');
$city_filter       = trim($_GET['city'] ?? '');

$sql = 'SELECT e.*, MIN(et.price) AS min_price, MAX(et.price) AS max_price, SUM(et.available_quantity) AS total_available 
        FROM events e 
        LEFT JOIN event_tickets et ON e.id = et.event_id 
        WHERE 1=1';
$params = [];

if ($selected_category !== '' && $selected_category !== 'All') {
    $sql .= ' AND e.category = :category';
    $params['category'] = $selected_category;
}

if ($search_query !== '') {
    $sql .= ' AND (e.title LIKE :q1 OR e.description LIKE :q2 OR e.venue LIKE :q3 OR e.city LIKE :q4)';
    $qTerm = '%' . $search_query . '%';
    $params['q1'] = $qTerm;
    $params['q2'] = $qTerm;
    $params['q3'] = $qTerm;
    $params['q4'] = $qTerm;
}

if ($city_filter !== '') {
    $sql .= ' AND e.city = :city';
    $params['city'] = $city_filter;
}

$sql .= ' GROUP BY e.id ORDER BY e.event_date ASC';

$stmt = $pdo->prepare($sql);
$stmt->execute($params);
$events = $stmt->fetchAll();

// Fetch all ticket tiers grouped by event_id for the modal
$ticketsStmt = $pdo->query('SELECT * FROM event_tickets ORDER BY price ASC');
$allTickets = $ticketsStmt->fetchAll();
$ticketsByEvent = [];
foreach ($allTickets as $t) {
    $ticketsByEvent[$t['event_id']][] = $t;
}

$categories = ['All', 'Concerts', 'Sports', 'Festivals', 'Theatre', 'Conference'];
$citiesStmt = $pdo->query('SELECT DISTINCT city FROM events WHERE city IS NOT NULL AND city != "" ORDER BY city');
$allCities = $citiesStmt->fetchAll(PDO::FETCH_COLUMN);

$full_nav = false;
$page_title = 'Event Tickets — Concerts, Sports & Shows | Wayfare';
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

<section class="section" style="padding-top:40px;">
  <div class="section-head" style="max-width:800px;">
    <p class="eyebrow">Live Experiences &amp; Entertainment</p>
    <h2>Discover &amp; Book Event Tickets</h2>
    <p class="section-text">
      From stadium cricket finals and high-energy music festivals to comedy nights and Sufi qawwalis. Get verified digital e-tickets instantly.
    </p>
  </div>

  <?php if ($booking_success): ?>
    <div class="alert-box alert-success" style="margin-bottom:28px;"><?= $booking_success ?></div>
  <?php endif; ?>
  <?php if ($booking_error): ?>
    <div class="alert-box alert-error" style="margin-bottom:28px;"><?= h($booking_error) ?></div>
  <?php endif; ?>

  <!-- Search & Category Filters -->
  <div class="event-header-bar">
    <nav class="category-filter-nav">
      <?php foreach ($categories as $cat): 
        $isActive = ($selected_category === $cat) || ($cat === 'All' && ($selected_category === '' || $selected_category === 'All'));
        $urlParams = [];
        if ($cat !== 'All') $urlParams['category'] = $cat;
        if ($city_filter) $urlParams['city'] = $city_filter;
        if ($search_query) $urlParams['search'] = $search_query;
        $catUrl = 'events.php' . (!empty($urlParams) ? '?' . http_build_query($urlParams) : '');
      ?>
        <a href="<?= $catUrl ?>" class="cat-pill <?= $isActive ? 'active' : '' ?>">
          <?= h($cat) ?>
        </a>
      <?php endforeach; ?>
    </nav>

    <form method="get" action="events.php" class="event-search-box">
      <?php if ($selected_category && $selected_category !== 'All'): ?>
        <input type="hidden" name="category" value="<?= h($selected_category) ?>">
      <?php endif; ?>
      
      <div class="event-search-input-wrap">
        <span class="event-search-icon">🔍</span>
        <input type="text" name="search" placeholder="Search event, artist, venue..." value="<?= h($search_query) ?>">
      </div>

      <select name="city" class="event-city-select" onchange="this.form.submit()">
        <option value="">All Cities</option>
        <?php foreach ($allCities as $c): ?>
          <option value="<?= h($c) ?>" <?= $city_filter === $c ? 'selected' : '' ?>>
            <?= h($c) ?>
          </option>
        <?php endforeach; ?>
      </select>

      <button type="submit" class="event-search-btn">Search</button>

      <?php if ($search_query !== '' || $city_filter !== '' || ($selected_category !== '' && $selected_category !== 'All')): ?>
        <a href="events.php" class="event-reset-btn" title="Reset all filters">Reset &times;</a>
      <?php endif; ?>
    </form>
  </div>

  <?php if ($city_filter): ?>
    <div style="margin-bottom:20px; display:flex; align-items:center; gap:10px;">
      <span style="font-size:14px; color:var(--gray);">Filtered by City: <strong><?= h($city_filter) ?></strong></span>
      <a href="events.php<?= $selected_category && $selected_category !== 'All' ? '?category=' . urlencode($selected_category) : '' ?>" style="font-size:12.5px; color:var(--primary); text-decoration:underline;">Clear city filter &times;</a>
    </div>
  <?php endif; ?>

  <!-- Events Listing Grid -->
  <div class="events-grid">
    <?php if (!empty($events)): ?>
      <?php foreach ($events as $event): 
        $eid = (int) $event['id'];
        $eventTickets = $ticketsByEvent[$eid] ?? [];
        $minPrice = $event['min_price'] ? (float) $event['min_price'] : 0;
        $totalAvail = (int) ($event['total_available'] ?? 0);
        $dateFormatted = date('M j, Y', strtotime($event['event_date']));
      ?>
        <div class="event-card">
          <div class="event-card-img-wrap">
            <img src="<?= h($event['image']) ?>" alt="<?= h($event['title']) ?>">
            <span class="event-cat-badge"><?= h($event['category']) ?></span>
            <span class="event-date-badge"><?= $dateFormatted ?></span>
          </div>

          <div class="event-card-body">
            <h3 class="event-title"><?= h($event['title']) ?></h3>
            <div class="event-meta-row">
              <span><?= h($event['venue']) ?>, <strong><?= h($event['city']) ?></strong></span>
            </div>
            <div class="event-meta-row">
              <span><?= h($event['event_time']) ?></span>
            </div>

            <p class="event-desc"><?= h($event['description']) ?></p>

            <div class="event-card-footer">
              <div class="event-price-from">
                Tickets from
                <strong>Rs <?= number_format($minPrice) ?></strong>
              </div>

              <button type="button" class="btn btn-open-modal" data-event-id="<?= $eid ?>">
                Get Tickets
              </button>
            </div>
          </div>
        </div>
      <?php endforeach; ?>
    <?php else: ?>
      <div class="card" style="grid-column:1/-1; text-align:center; padding:60px 20px;">
        <p style="font-size:18px; margin-bottom:12px; font-weight:700; color:var(--gray);">No Events</p>
        <h3>No events found</h3>
        <p>No events matched your current search filters. Try viewing all categories.</p>
        <a href="events.php" class="btn" style="margin-top:16px;">View All Events</a>
      </div>
    <?php endif; ?>
  </div>
</section>

<!-- Interactive Ticket Tier Booking Modal -->
<div class="event-modal-overlay" id="event-modal-overlay">
  <div class="event-modal" id="event-modal">
    <div class="event-modal-header">
      <div>
        <p class="eyebrow" id="modal-event-category">Concert</p>
        <h3 id="modal-event-title" style="font-size:24px; color:var(--dark); margin-bottom:4px;">Event Title</h3>
        <p id="modal-event-meta" style="font-size:13px; color:var(--gray); margin:0;">Venue &bull; Date</p>
      </div>
      <button type="button" class="event-modal-close" id="modal-close-btn">&times;</button>
    </div>

    <form method="post" action="events.php" id="event-booking-form">
      <input type="hidden" name="action" value="book_event_ticket">
      <input type="hidden" name="event_id" id="modal-input-event-id" value="">
      <input type="hidden" name="ticket_id" id="modal-input-ticket-id" value="">
      <input type="hidden" name="quantity" id="modal-input-quantity" value="1">

      <div class="event-modal-body">
        <h4 style="font-size:15px; text-transform:uppercase; color:var(--gray); margin-bottom:12px;">Select Ticket Tier</h4>
        
        <div class="ticket-tier-list" id="modal-tickets-list">
          <!-- Dynamic ticket tiers inserted here -->
        </div>

        <!-- PAYMENT METHOD SELECTION -->
        <div class="payment-method-section" style="margin-top:16px; background:#ffffff; border:1.5px solid #e2e8f0; border-radius:12px; padding:14px;">
          <span style="display:block; font-size:12.5px; font-weight:700; text-transform:uppercase; color:var(--dark); margin-bottom:8px;">
            Select Payment Gateway
          </span>

          <div class="payment-options-grid" style="display:grid; grid-template-columns:1fr 1fr; gap:8px; margin-bottom:12px;">
            <label class="modal-pay-option active" id="m-opt-card" style="display:flex; align-items:center; gap:6px; background:#fff; padding:8px 12px; border-radius:8px; border:1.5px solid var(--primary); font-size:12.5px; font-weight:600; cursor:pointer;">
              <input type="radio" name="payment_method" value="Card" checked onchange="updateEventPayFields('card')">
              <span>💳 Debit / Credit Card</span>
            </label>
            <label class="modal-pay-option" id="m-opt-ep" style="display:flex; align-items:center; gap:6px; background:#fff; padding:8px 12px; border-radius:8px; border:1.5px solid #e2e8f0; font-size:12.5px; font-weight:600; cursor:pointer;">
              <input type="radio" name="payment_method" value="Easypaisa" onchange="updateEventPayFields('easypaisa')">
              <span>📱 Easypaisa</span>
            </label>
            <label class="modal-pay-option" id="m-opt-jc" style="display:flex; align-items:center; gap:6px; background:#fff; padding:8px 12px; border-radius:8px; border:1.5px solid #e2e8f0; font-size:12.5px; font-weight:600; cursor:pointer;">
              <input type="radio" name="payment_method" value="JazzCash" onchange="updateEventPayFields('jazzcash')">
              <span>📲 JazzCash</span>
            </label>
            <label class="modal-pay-option" id="m-opt-bt" style="display:flex; align-items:center; gap:6px; background:#fff; padding:8px 12px; border-radius:8px; border:1.5px solid #e2e8f0; font-size:12.5px; font-weight:600; cursor:pointer;">
              <input type="radio" name="payment_method" value="BankTransfer" onchange="updateEventPayFields('bank')">
              <span>🏦 Bank Transfer</span>
            </label>
          </div>

          <!-- Payment details sub-input -->
          <div id="event-pay-details" style="font-size:12.5px;">
            <div id="event-field-card">
              <div style="margin-bottom:6px;">
                <label style="font-size:11px; font-weight:700; color:#475569; display:block; margin-bottom:2px;">Card Number (Exactly 15 digits)</label>
                <input type="text" name="card_number" id="m-card-num" placeholder="123456789012345" maxlength="15" style="padding:7px 10px; border:1px solid #cbd5e1; border-radius:6px; font-size:12.5px; width:100%;" oninput="this.value = this.value.replace(/[^0-9]/g, '')">
              </div>
              <div style="display:grid; grid-template-columns:1fr 1fr; gap:6px;">
                <div>
                  <label style="font-size:11px; font-weight:700; color:#475569; display:block; margin-bottom:2px;">Expiry (MM/YY)</label>
                  <input type="text" name="card_expiry" id="m-card-exp" placeholder="MM/YY" maxlength="5" style="padding:7px 10px; border:1px solid #cbd5e1; border-radius:6px; font-size:12.5px; width:100%;">
                </div>
                <div>
                  <label style="font-size:11px; font-weight:700; color:#475569; display:block; margin-bottom:2px;">CVV (3 digits)</label>
                  <input type="password" name="card_cvv" id="m-card-cvv" placeholder="123" maxlength="3" style="padding:7px 10px; border:1px solid #cbd5e1; border-radius:6px; font-size:12.5px; width:100%;" oninput="this.value = this.value.replace(/[^0-9]/g, '')">
                </div>
              </div>
            </div>

            <div id="event-field-wallet" class="hidden" style="display:none;">
              <label style="font-size:11px; font-weight:700; color:#475569; display:block; margin-bottom:2px;">Easypaisa Mobile Number</label>
              <input type="text" name="easypaisa_num" id="m-ep-num" placeholder="03XXXXXXXXX" maxlength="11" style="padding:7px 10px; border:1px solid #cbd5e1; border-radius:6px; font-size:12.5px; width:100%;" oninput="this.value = this.value.replace(/[^0-9]/g, '')">
              <span style="font-size:10.5px; color:#64748b; margin-top:2px; display:block;">Enter 11-digit mobile number (e.g. 03001234567).</span>
            </div>

            <div id="event-field-jazzcash" class="hidden" style="display:none;">
              <label style="font-size:11px; font-weight:700; color:#475569; display:block; margin-bottom:2px;">JazzCash Mobile Number</label>
              <input type="text" name="jazzcash_num" id="m-jc-num" placeholder="03XXXXXXXXX" maxlength="11" style="padding:7px 10px; border:1px solid #cbd5e1; border-radius:6px; font-size:12.5px; width:100%;" oninput="this.value = this.value.replace(/[^0-9]/g, '')">
              <span style="font-size:10.5px; color:#64748b; margin-top:2px; display:block;">Enter 11-digit JazzCash mobile number (e.g. 03001234567).</span>
            </div>

            <div id="event-field-bank" class="hidden" style="display:none;">
              <div style="margin-bottom:6px;">
                <label style="font-size:11px; font-weight:700; color:#475569; display:block; margin-bottom:2px;">Bank Name</label>
                <input type="text" name="bank_name" id="m-bank-name" placeholder="e.g. HBL, Meezan, UBL" style="padding:7px 10px; border:1px solid #cbd5e1; border-radius:6px; font-size:12.5px; width:100%;">
              </div>
              <div style="margin-bottom:6px;">
                <label style="font-size:11px; font-weight:700; color:#475569; display:block; margin-bottom:2px;">Account Title</label>
                <input type="text" name="account_title" id="m-bank-title" placeholder="Full name on bank account" style="padding:7px 10px; border:1px solid #cbd5e1; border-radius:6px; font-size:12.5px; width:100%;">
              </div>
              <div>
                <label style="font-size:11px; font-weight:700; color:#475569; display:block; margin-bottom:2px;">IBAN / Account Number</label>
                <input type="text" name="account_number" id="m-bank-acc" placeholder="PK00XXXX0000000000000000" maxlength="34" style="padding:7px 10px; border:1px solid #cbd5e1; border-radius:6px; font-size:12.5px; width:100%;">
                <span style="font-size:10.5px; color:#64748b; margin-top:2px; display:block;">Enter IBAN (24 chars) or account number (10-34 chars).</span>
              </div>
            </div>
          </div>
        </div>

        <!-- Cancellation & Refund Policy Notice -->
        <div style="margin-top:12px; padding:10px 14px; background:#fffbeb; border:1px solid #fef3c7; border-radius:8px; font-size:12px; color:#92400e; display:flex; align-items:flex-start; gap:8px;">
          <span style="font-weight:700;">Policy:</span>
          <span>
            <strong>30% Cancellation Fee:</strong> If cancelled, 30% of the total amount is deducted and <strong>70% refund</strong> is credited back to your account.
          </span>
        </div>

        <div style="background:var(--panel); border-radius:12px; padding:16px 20px; display:flex; justify-content:space-between; align-items:center; margin-top:16px;">
          <div>
            <span style="font-size:12px; text-transform:uppercase; font-weight:700; color:var(--gray);">Order Total:</span>
            <div style="font-family:'Big Shoulders Display',sans-serif; font-size:24px; font-weight:800; color:var(--dark);" id="modal-total-display">Rs 0</div>
          </div>
          <button type="submit" class="search-btn" id="modal-submit-btn" style="width:auto; padding:12px 28px; margin:0;" disabled onclick="return validateEventModalPayment()">
            Confirm &amp; Pay Tickets
          </button>
        </div>
      </div>
    </form>
  </div>
</div>

<?php include __DIR__ . '/includes/footer_full.php'; ?>

<script>
const EVENTS_DATA = <?= json_encode($events) ?>;
const TICKETS_BY_EVENT = <?= json_encode($ticketsByEvent) ?>;

document.addEventListener("DOMContentLoaded", () => {
  const overlay = document.getElementById("event-modal-overlay");
  const closeBtn = document.getElementById("modal-close-btn");
  const modalTitle = document.getElementById("modal-event-title");
  const modalCategory = document.getElementById("modal-event-category");
  const modalMeta = document.getElementById("modal-event-meta");
  const modalInputEid = document.getElementById("modal-input-event-id");
  const modalInputTid = document.getElementById("modal-input-ticket-id");
  const modalInputQty = document.getElementById("modal-input-quantity");
  const modalTicketsList = document.getElementById("modal-tickets-list");
  const modalTotal = document.getElementById("modal-total-display");
  const modalSubmit = document.getElementById("modal-submit-btn");

  let activeTicketId = null;
  let activePrice = 0;
  let activeQty = 1;

  // Open Modal
  document.querySelectorAll(".btn-open-modal").forEach(btn => {
    btn.addEventListener("click", () => {
      const eid = parseInt(btn.getAttribute("data-event-id"));
      const event = EVENTS_DATA.find(e => parseInt(e.id) === eid);
      const tickets = TICKETS_BY_EVENT[eid] || [];

      if (!event) return;

      modalTitle.innerText = event.title;
      modalCategory.innerText = event.category;
      modalMeta.innerText = `${event.venue}, ${event.city} • ${event.event_date} at ${event.event_time}`;
      modalInputEid.value = eid;

      // Populate tickets
      modalTicketsList.innerHTML = "";
      activeTicketId = null;
      activePrice = 0;
      activeQty = 1;
      modalInputQty.value = 1;

      if (tickets.length === 0) {
        modalTicketsList.innerHTML = `<p style="color:var(--gray);">No tickets available for this event right now.</p>`;
      } else {
        tickets.forEach((t, idx) => {
          const isSoldOut = parseInt(t.available_quantity) <= 0;
          const isLow = parseInt(t.available_quantity) <= 10 && !isSoldOut;

          const card = document.createElement("div");
          card.className = `ticket-tier-card ${idx === 0 && !isSoldOut ? 'selected' : ''}`;
          if (isSoldOut) card.style.opacity = "0.5";

          card.innerHTML = `
            <div class="tier-info">
              <h4>${t.ticket_type}</h4>
              <div class="tier-availability ${isSoldOut ? 'soldout' : (isLow ? 'low' : '')}">
                ${isSoldOut ? 'SOLD OUT' : `${t.available_quantity} available (Total: ${t.total_quantity})`}
              </div>
            </div>
            <div class="tier-pricing">
              <div class="tier-price">Rs ${Number(t.price).toLocaleString()}</div>
              ${!isSoldOut ? `
                <div class="qty-stepper">
                  <button type="button" class="qty-btn qty-minus" ${idx === 0 ? '' : 'disabled'}>-</button>
                  <span class="qty-val">${idx === 0 ? activeQty : 1}</span>
                  <button type="button" class="qty-btn qty-plus" ${idx === 0 ? '' : 'disabled'}>+</button>
                </div>
              ` : `<span style="font-size:12px; color:firebrick; font-weight:700;">Unavailable</span>`}
            </div>
          `;

          if (!isSoldOut) {
            if (idx === 0) {
              activeTicketId = t.id;
              activePrice = parseFloat(t.price);
              modalInputTid.value = t.id;
            }

            // Click tier to select
            card.addEventListener("click", (e) => {
              if (e.target.classList.contains("qty-btn")) return;
              document.querySelectorAll(".ticket-tier-card").forEach(c => {
                c.classList.remove("selected");
                c.querySelectorAll(".qty-btn").forEach(b => b.disabled = true);
              });
              card.classList.add("selected");
              card.querySelectorAll(".qty-btn").forEach(b => b.disabled = false);

              activeTicketId = t.id;
              activePrice = parseFloat(t.price);
              activeQty = 1;
              card.querySelector(".qty-val").innerText = activeQty;
              modalInputTid.value = t.id;
              modalInputQty.value = activeQty;
              updateTotal();
            });

            // Minus / Plus buttons
            const minusBtn = card.querySelector(".qty-minus");
            const plusBtn = card.querySelector(".qty-plus");
            const qtyVal = card.querySelector(".qty-val");

            if (minusBtn && plusBtn) {
              minusBtn.addEventListener("click", (e) => {
                e.stopPropagation();
                if (activeQty > 1) {
                  activeQty--;
                  qtyVal.innerText = activeQty;
                  modalInputQty.value = activeQty;
                  updateTotal();
                }
              });

              plusBtn.addEventListener("click", (e) => {
                e.stopPropagation();
                const maxAvailable = Math.min(10, parseInt(t.available_quantity));
                if (activeQty < maxAvailable) {
                  activeQty++;
                  qtyVal.innerText = activeQty;
                  modalInputQty.value = activeQty;
                  updateTotal();
                }
              });
            }
          }

          modalTicketsList.appendChild(card);
        });
      }

      updateTotal();
      overlay.classList.add("active");
    });
  });

  function updateTotal() {
    if (activeTicketId && activePrice > 0) {
      const tot = activePrice * activeQty;
      modalTotal.innerText = `Rs ${tot.toLocaleString()}`;
      modalSubmit.disabled = false;
      modalSubmit.innerText = `Confirm & Purchase ${activeQty} Ticket${activeQty > 1 ? 's' : ''}`;
    } else {
      modalTotal.innerText = "Rs 0";
      modalSubmit.disabled = true;
    }
  }

  window.updateEventPayFields = function(mode) {
    const cardF = document.getElementById("event-field-card");
    const walletF = document.getElementById("event-field-wallet");
    const jcF = document.getElementById("event-field-jazzcash");
    const bankF = document.getElementById("event-field-bank");
    const optCard = document.getElementById("m-opt-card");
    const optEp = document.getElementById("m-opt-ep");
    const optJc = document.getElementById("m-opt-jc");
    const optBt = document.getElementById("m-opt-bt");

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

  window.validateEventModalPayment = function() {
    const form = document.getElementById("event-booking-form");
    if (!form) return true;
    const methodInp = form.querySelector('input[name="payment_method"]:checked');
    const method = methodInp ? methodInp.value : 'Card';

    if (method === 'Card') {
      const cardNum = (document.getElementById("m-card-num")?.value || '').replace(/\s+/g, '');
      const cardExp = (document.getElementById("m-card-exp")?.value || '').trim();
      const cardCvv = (document.getElementById("m-card-cvv")?.value || '').trim();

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
      const epNum = (document.getElementById("m-ep-num")?.value || '').trim();
      if (!/^03\d{9}$/.test(epNum)) {
        alert('Invalid Easypaisa Number! Must be an 11-digit Pakistani mobile number starting with 03 (e.g. 03001234567).');
        return false;
      }
    } else if (method === 'JazzCash') {
      const jcNum = (document.getElementById("m-jc-num")?.value || '').trim();
      if (!/^03\d{9}$/.test(jcNum)) {
        alert('Invalid JazzCash Number! Must be an 11-digit Pakistani mobile number starting with 03 (e.g. 03001234567).');
        return false;
      }
    } else if (method === 'BankTransfer') {
      const bankName = (document.getElementById("m-bank-name")?.value || '').trim();
      const bankTitle = (document.getElementById("m-bank-title")?.value || '').trim();
      const bankAcc = (document.getElementById("m-bank-acc")?.value || '').trim();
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

  // Close Modal
  closeBtn.addEventListener("click", () => overlay.classList.remove("active"));
  overlay.addEventListener("click", (e) => {
    if (e.target === overlay) overlay.classList.remove("active");
  });
});
</script>
</body>
</html>
