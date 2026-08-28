<?php
/**
 * guides.php
 * Certified Local Tour Guides Directory & Direct Guide Reservation.
 */

require_once __DIR__ . '/config.php';
require_once __DIR__ . '/api_config.php';

$booking_success = '';
$booking_error   = '';

// Handle Direct Guide Booking & Payment Submission
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'book_guide') {
    if (!is_logged_in()) {
        header('Location: signin.php');
        exit;
    }

    $guide_id        = (int)($_POST['guide_id'] ?? 0);
    $attraction_id   = !empty($_POST['attraction_id']) ? (int)$_POST['attraction_id'] : null;
    $booking_date    = trim($_POST['booking_date'] ?? '');
    $duration        = trim($_POST['duration'] ?? 'Full Day (8 Hours)');
    $payment_method  = trim($_POST['payment_method'] ?? 'Card');

    // Card inputs
    $card_number     = preg_replace('/\s+/', '', trim($_POST['card_number'] ?? ''));
    $card_holder     = trim($_POST['card_holder'] ?? '');
    $card_expiry     = trim($_POST['card_expiry'] ?? '');
    $card_cvv        = trim($_POST['card_cvv'] ?? '');

    // Easypaisa & JazzCash inputs
    $easypaisa_num   = preg_replace('/\s+/', '', trim($_POST['easypaisa_num'] ?? ''));
    $jazzcash_num    = preg_replace('/\s+/', '', trim($_POST['jazzcash_num'] ?? ''));
    $bank_name       = trim($_POST['bank_name'] ?? '');
    $account_title   = trim($_POST['account_title'] ?? '');
    $account_number  = trim($_POST['account_number'] ?? '');

    // Server-side Guide Price Lookup (Never trust browser price)
    $gCheck = $pdo->prepare('SELECT * FROM guides WHERE id = :id AND status = "Available"');
    $gCheck->execute(['id' => $guide_id]);
    $guide = $gCheck->fetch();

    if (!$guide) {
        $booking_error = 'Selected tour guide is currently unavailable. Please choose another guide.';
    } elseif ($booking_date === '' || strtotime($booking_date) < strtotime('today')) {
        $booking_error = 'Please select a valid tour date (today or a future date).';
    } else {
        $guide_fee = (float)$guide['price'];
        $is_payment_valid = true;
        $masked_card = null;
        $clean_ep_number = null;

        // Strict Server-Side Payment Validation (PART 10-15)
        if ($payment_method === 'Card') {
            // 1. Card Number: EXACTLY 15 digits numeric only
            if (!preg_match('/^\d{15}$/', $card_number)) {
                $is_payment_valid = false;
                $booking_error = 'Invalid Card Number. Must be exactly 15 numeric digits without spaces or letters.';
            }
            // 2. CVV: EXACTLY 3 digits numeric only
            elseif (!preg_match('/^\d{3}$/', $card_cvv)) {
                $is_payment_valid = false;
                $booking_error = 'Invalid CVV. Must be exactly 3 numeric digits.';
            }
            // 3. Expiry: MM/YY not expired
            elseif (!preg_match('/^(0[1-9]|1[0-2])\/([0-9]{2})$/', $card_expiry, $matches)) {
                $is_payment_valid = false;
                $booking_error = 'Invalid expiry date format. Use MM/YY (e.g. 12/28).';
            } else {
                $expMonth = (int)$matches[1];
                $expYear  = 2000 + (int)$matches[2];
                $currentYear  = (int)date('Y');
                $currentMonth = (int)date('m');

                if ($expYear < $currentYear || ($expYear === $currentYear && $expMonth < $currentMonth)) {
                    $is_payment_valid = false;
                    $booking_error = 'Card has expired. Please use an active card.';
                }
            }

            if ($is_payment_valid) {
                $masked_card = 'Card (•••• ' . substr($card_number, -4) . ')';
            }
        } elseif ($payment_method === 'Easypaisa') {
            // Easypaisa: 03XXXXXXXXX format (11 digits numeric)
            if (!preg_match('/^03\d{9}$/', $easypaisa_num)) {
                $is_payment_valid = false;
                $booking_error = 'Invalid Easypaisa mobile number. Must be an 11-digit Pakistani mobile number (e.g. 03001234567).';
            } else {
                $clean_ep_number = $easypaisa_num;
            }
        } elseif ($payment_method === 'JazzCash') {
            // JazzCash: 03XXXXXXXXX format (11 digits numeric)
            if (!preg_match('/^03\d{9}$/', $jazzcash_num)) {
                $is_payment_valid = false;
                $booking_error = 'Invalid JazzCash mobile number. Must be an 11-digit Pakistani mobile number (e.g. 03001234567).';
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

        // Process Demo/Gateway Payment & Save Record
        if ($is_payment_valid) {
            try {
                $pdo->beginTransaction();

                // 1. Create Guide Booking Record
                $gbStmt = $pdo->prepare('
                    INSERT INTO guide_bookings (user_id, attraction_id, guide_id, guide_fee, booking_date, duration, status)
                    VALUES (:uid, :att_id, :gid, :fee, :bdate, :dur, "confirmed")
                ');
                $gbStmt->execute([
                    'uid'    => $_SESSION['user_id'],
                    'att_id' => $attraction_id,
                    'gid'    => $guide_id,
                    'fee'    => $guide_fee,
                    'bdate'  => $booking_date,
                    'dur'    => $duration,
                ]);
                $new_gb_id = $pdo->lastInsertId();

                // 2. Generate secure transaction reference
                $txn_ref = generate_transaction_reference('WF-GDE');

                // 3. Create Payment Transaction Record in payments table
                $payStmt = $pdo->prepare('
                    INSERT INTO payments (booking_id, booking_type, user_id, amount, base_amount, guide_fee, payment_method, transaction_reference, card_masked, easypaisa_number, account_reference, payment_status)
                    VALUES (:bid, "guide", :uid, :amt, 0.00, :fee, :pm, :tref, :cmask, :epnum, :accref, "Successful")
                ');
                $account_ref = null;
                if ($payment_method === 'BankTransfer') {
                    $account_ref = $bank_name . ' | ' . $account_title . ' | ' . $account_number;
                }
                $payStmt->execute([
                    'bid'    => $new_gb_id,
                    'uid'    => $_SESSION['user_id'],
                    'amt'    => $guide_fee,
                    'fee'    => $guide_fee,
                    'pm'     => $payment_method,
                    'tref'   => $txn_ref,
                    'cmask'  => $masked_card,
                    'epnum'  => $clean_ep_number,
                    'accref' => $account_ref,
                ]);

                $pdo->commit();

                // 4. Send Confirmation Email via Symfony Mailer
                $uStmt = $pdo->prepare('SELECT name, email FROM users WHERE id = :id');
                $uStmt->execute(['id' => $_SESSION['user_id']]);
                $user = $uStmt->fetch();

                if ($user) {
                    require_once __DIR__ . '/includes/mailer.php';
                    $guideEmailData = [
                        'ref_code'          => 'WF-GD-' . str_pad($new_gb_id, 5, '0', STR_PAD_LEFT),
                        'type'              => 'Private Tour Guide Service',
                        'title_or_route'    => 'Guided Tour with ' . $guide['name'] . ' (' . $guide['city'] . ')',
                        'operator_or_venue' => $duration . ' &bull; ' . $guide['languages'],
                        'date'              => date('M j, Y', strtotime($booking_date)),
                        'seat_or_qty'       => '1 Dedicated Private Guide',
                        'total_amount'      => $guide_fee,
                        'payment_method'    => $payment_method . ($masked_card ? ' (' . $masked_card . ')' : ($clean_ep_number ? ' (' . $clean_ep_number . ')' : '')),
                        'ticket_url'        => 'http://localhost:8000/my_bookings.php',
                    ];
                    sendBookingConfirmation($guideEmailData, $user['email'], $user['name']);
                }

                $booking_success = 'Guide <strong>' . h($guide['name']) . '</strong> booked & paid successfully for <strong>' . date('M j, Y', strtotime($booking_date)) . '</strong> (Rs ' . number_format($guide_fee) . ' via ' . h($payment_method) . ')! Txn Ref: <code>' . $txn_ref . '</code>. A confirmation has been sent to your email.';

            } catch (Exception $e) {
                if ($pdo->inTransaction()) $pdo->rollBack();
                $booking_error = 'Error processing booking: ' . $e->getMessage();
            }
        }
    }
}

// Search and Filter parameters
$search_query = trim($_GET['search'] ?? '');
$city_filter  = trim($_GET['city'] ?? '');
$selected_gid = (int)($_GET['selected_guide_id'] ?? 0);
$linked_att_id = (int)($_GET['attraction_id'] ?? 0);

$sql = 'SELECT * FROM guides WHERE status != "Suspended"';
$params = [];

if ($search_query !== '') {
    $sql .= ' AND (name LIKE :q1 OR description LIKE :q2 OR languages LIKE :q3)';
    $like = '%' . $search_query . '%';
    $params['q1'] = $like;
    $params['q2'] = $like;
    $params['q3'] = $like;
}

if ($city_filter !== '' && $city_filter !== 'All') {
    $sql .= ' AND city = :city';
    $params['city'] = $city_filter;
}

$sql .= ' ORDER BY experience_years DESC, price ASC';
$stmt = $pdo->prepare($sql);
$stmt->execute($params);
$guides = $stmt->fetchAll();

$citiesList = ['All', 'Islamabad', 'Lahore', 'Karachi', 'Hunza', 'Skardu', 'Murree', 'Swat', 'Multan', 'Peshawar'];

$full_nav = false;
$page_title = 'Verified Tour Guides in Pakistan — Wayfare';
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
<style>
  .guide-grid {
    display: grid;
    grid-template-columns: repeat(auto-fill, minmax(320px, 1fr));
    gap: 24px;
  }
  .guide-card-lg {
    background: #fff;
    border: 1px solid var(--border);
    border-radius: 16px;
    padding: 24px;
    display: flex;
    flex-direction: column;
    box-shadow: 0 4px 15px rgba(0,0,0,0.03);
    transition: transform 0.2s ease, box-shadow 0.2s ease;
  }
  .guide-card-lg:hover {
    transform: translateY(-4px);
    box-shadow: 0 12px 30px rgba(0,0,0,0.08);
  }
  .guide-top {
    display: flex;
    gap: 16px;
    margin-bottom: 16px;
  }
  .guide-photo {
    width: 72px;
    height: 72px;
    border-radius: 50%;
    object-fit: cover;
    border: 3px solid var(--primary);
    background: #f1f5f9;
  }
  .guide-badge-exp {
    background: #ecfdf5;
    color: #065f46;
    border: 1px solid #a7f3d0;
    padding: 3px 8px;
    border-radius: 6px;
    font-size: 11.5px;
    font-weight: 700;
  }
  .modal-overlay {
    position: fixed;
    top: 0; left: 0; right: 0; bottom: 0;
    background: rgba(15, 23, 42, 0.75);
    backdrop-filter: blur(4px);
    display: flex;
    align-items: center;
    justify-content: center;
    padding: 20px;
    z-index: 1000;
    opacity: 0;
    visibility: hidden;
    transition: opacity 0.2s ease, visibility 0.2s ease;
  }
  .modal-overlay.active {
    opacity: 1;
    visibility: visible;
  }
  .modal-box {
    background: #fff;
    border-radius: 16px;
    width: 100%;
    max-width: 520px;
    max-height: 90vh;
    overflow-y: auto;
    padding: 28px;
    box-shadow: 0 20px 40px rgba(0,0,0,0.25);
    position: relative;
  }
  .pay-tab {
    display: flex;
    align-items: center;
    gap: 8px;
    background: #fff;
    padding: 10px 14px;
    border-radius: 8px;
    border: 1.5px solid #e2e8f0;
    font-size: 13px;
    font-weight: 600;
    cursor: pointer;
    flex: 1;
  }
  .pay-tab.active {
    border-color: var(--primary);
    background: #f0fdf4;
  }
</style>
</head>
<body>

<?php include __DIR__ . '/includes/header.php'; ?>

<section class="section" style="padding-top: 30px;">
  <div class="section-head">
    <p class="eyebrow">Expert Local Companions</p>
    <h2>Certified Tour Guides</h2>
    <p class="results-summary">Hire licensed local historians, mountain trek leaders, and cultural storytellers for unforgettable journeys.</p>
  </div>

  <?php if ($booking_success): ?>
    <div class="alert-box alert-success" style="margin-bottom:24px;">
      <?= $booking_success ?>
    </div>
  <?php endif; ?>

  <?php if ($booking_error): ?>
    <div class="alert-box alert-error" style="margin-bottom:24px;">
      <?= h($booking_error) ?>
    </div>
  <?php endif; ?>

  <!-- SEARCH & CITY FILTER -->
  <div class="card" style="margin-bottom: 28px; padding: 18px 20px;">
    <form method="get" action="guides.php" style="display: grid; grid-template-columns: 2fr 1.5fr auto auto; gap: 12px; align-items: end;">
      <div class="field" style="margin:0;">
        <label for="g-search">Search by Guide or Language</label>
        <input type="text" name="search" id="g-search" placeholder="e.g. Ahmed, Urdu, Trekking..." value="<?= h($search_query) ?>">
      </div>

      <div class="field" style="margin:0;">
        <label for="g-city">Select City / Region</label>
        <select name="city" id="g-city">
          <?php foreach ($citiesList as $c): ?>
            <option value="<?= $c === 'All' ? '' : h($c) ?>" <?= ($city_filter === $c || ($c === 'All' && $city_filter === '')) ? 'selected' : '' ?>>
              <?= h($c) ?>
            </option>
          <?php endforeach; ?>
        </select>
      </div>

      <button type="submit" class="search-btn" style="height:44px; padding:0 24px;">Find Guides</button>

      <?php if ($search_query !== '' || $city_filter !== ''): ?>
        <a href="guides.php" class="btn" style="height:44px; background:#64748b; display:inline-flex; align-items:center; justify-content:center;">Reset</a>
      <?php endif; ?>
    </form>
  </div>

  <!-- GUIDES DIRECTORY GRID -->
  <?php if (!empty($guides)): ?>
    <div class="guide-grid">
      <?php foreach ($guides as $g): ?>
        <div class="guide-card-lg">
          <div class="guide-top">
            <img src="<?= h($g['profile_image'] ?: 'folk.jpg') ?>" alt="<?= h($g['name']) ?>" class="guide-photo" onerror="this.src='folk.jpg'">
            <div>
              <h3 style="font-size:20px; font-weight:800; color:var(--dark); margin:0 0 4px 0;"><?= h($g['name']) ?></h3>
              <span style="font-size:13px; color:var(--gray); display:block; margin-bottom:6px;">📍 <?= h($g['city']) ?></span>
              <span class="guide-badge-exp"><?= (int)$g['experience_years'] ?> Years Experience</span>
            </div>
          </div>

          <div style="margin-bottom:14px; font-size:13px; color:#475569;">
            <div style="margin-bottom:4px;">🗣️ <strong>Languages:</strong> <?= h($g['languages']) ?></div>
            <div>⚡ <strong>Status:</strong> <span style="color:#10b981; font-weight:700;">✓ <?= h($g['availability']) ?></span></div>
          </div>

          <p style="font-size:13.5px; color:#334155; line-height:1.55; margin-bottom:20px; flex-grow:1;">
            <?= h($g['description']) ?>
          </p>

          <div style="display:flex; justify-content:space-between; align-items:center; padding-top:16px; border-top:1px solid #f1f5f9;">
            <div>
              <span style="font-size:11px; text-transform:uppercase; color:var(--gray); display:block; font-weight:700;">Daily Guide Rate</span>
              <strong style="font-size:19px; color:var(--dark);">Rs <?= number_format($g['price']) ?></strong>
              <span style="font-size:11.5px; color:var(--gray);">/ day</span>
            </div>

            <button type="button" class="btn" style="padding:9px 18px;" 
                    onclick="openGuideHireModal(<?= (int)$g['id'] ?>, '<?= addslashes($g['name']) ?>', '<?= addslashes($g['city']) ?>', <?= (float)$g['price'] ?>)">
              Hire Guide &rarr;
            </button>
          </div>
        </div>
      <?php endforeach; ?>
    </div>
  <?php else: ?>
    <div class="card" style="text-align:center; padding:60px 20px;">
      <h3 style="margin-bottom:8px;">No guides found</h3>
      <p style="color:var(--gray);">Try selecting another city or reset your search filters.</p>
      <a href="guides.php" class="btn" style="margin-top:16px;">View All Guides</a>
    </div>
  <?php endif; ?>
</section>

<!-- HIRE & PAY GUIDE MODAL -->
<div class="modal-overlay" id="hireModal" onclick="if(event.target===this) closeHireModal()">
  <div class="modal-box">
    <button type="button" onclick="closeHireModal()" style="position:absolute; top:16px; right:16px; background:none; border:none; font-size:22px; cursor:pointer; color:#64748b;">&times;</button>
    
    <p class="eyebrow" style="margin-bottom:4px;">Secure Guide Booking</p>
    <h3 style="font-size:22px; margin:0 0 16px 0;" id="h-guide-name">Book Guide Service</h3>

    <!-- Pricing Summary Box (Always visible) -->
    <div style="background:#f8fafc; border:1px solid #e2e8f0; border-radius:12px; padding:14px; margin-bottom:16px;">
      <div style="display:flex; justify-content:space-between; margin-bottom:6px; font-size:13.5px;">
        <span style="color:var(--gray);">City:</span>
        <strong id="h-guide-city">-</strong>
      </div>
      <div style="display:flex; justify-content:space-between; font-size:14px; font-weight:800; border-top:1px dashed #cbd5e1; padding-top:6px; margin-top:6px;">
        <span>Total Guide Fee:</span>
        <span style="color:var(--primary); font-size:17px;" id="h-guide-fee">Rs 0</span>
      </div>
    </div>

    <?php if (is_logged_in()): ?>
      <form method="post" action="guides.php" id="hireForm" onsubmit="return validatePaymentClientSide()">
        <input type="hidden" name="action" value="book_guide">
        <input type="hidden" name="guide_id" id="h-guide-id" value="">
        <input type="hidden" name="attraction_id" id="h-att-id" value="<?= $linked_att_id ?: '' ?>">

        <div class="field">
          <label for="h-date">Service Date</label>
          <input type="date" name="booking_date" id="h-date" required min="<?= date('Y-m-d') ?>" value="<?= date('Y-m-d') ?>">
        </div>

        <div class="field">
          <label for="h-duration">Duration</label>
          <select name="duration" id="h-duration">
            <option value="Full Day (8 Hours)">Full Day (8 Hours)</option>
            <option value="Half Day (4 Hours)">Half Day (4 Hours)</option>
          </select>
        </div>

        <!-- PAYMENT METHOD SELECTOR -->
        <div style="margin-top:16px;">
          <label style="display:block; font-size:12.5px; font-weight:700; text-transform:uppercase; color:var(--dark); margin-bottom:8px;">
            Select Payment Gateway
          </label>

          <div style="display:grid; grid-template-columns:1fr 1fr; gap:8px; margin-bottom:14px;">
            <label class="pay-tab active" id="tab-card" style="display:flex; align-items:center; gap:6px; background:#fff; padding:8px 12px; border-radius:8px; border:1.5px solid var(--primary); font-size:12.5px; font-weight:600; cursor:pointer;">
              <input type="radio" name="payment_method" value="Card" checked onchange="togglePayTabs('Card')">
              <span>💳 Card</span>
            </label>
            <label class="pay-tab" id="tab-ep" style="display:flex; align-items:center; gap:6px; background:#fff; padding:8px 12px; border-radius:8px; border:1.5px solid #e2e8f0; font-size:12.5px; font-weight:600; cursor:pointer;">
              <input type="radio" name="payment_method" value="Easypaisa" onchange="togglePayTabs('Easypaisa')">
              <span>📱 Easypaisa</span>
            </label>
            <label class="pay-tab" id="tab-jc" style="display:flex; align-items:center; gap:6px; background:#fff; padding:8px 12px; border-radius:8px; border:1.5px solid #e2e8f0; font-size:12.5px; font-weight:600; cursor:pointer;">
              <input type="radio" name="payment_method" value="JazzCash" onchange="togglePayTabs('JazzCash')">
              <span>📲 JazzCash</span>
            </label>
            <label class="pay-tab" id="tab-bt" style="display:flex; align-items:center; gap:6px; background:#fff; padding:8px 12px; border-radius:8px; border:1.5px solid #e2e8f0; font-size:12.5px; font-weight:600; cursor:pointer;">
              <input type="radio" name="payment_method" value="BankTransfer" onchange="togglePayTabs('BankTransfer')">
              <span>🏦 Bank</span>
            </label>
          </div>

          <!-- CARD FORM (15 digits, CVV 3 digits, Expiry) -->
          <div id="card-fields">
            <div class="field">
              <label for="card_num">Card Number (Exactly 15 digits)</label>
              <input type="text" name="card_number" id="card_num" placeholder="123456789012345" maxlength="15" 
                     oninput="this.value = this.value.replace(/[^0-9]/g, '')">
              <span style="font-size:11px; color:#64748b;">Must be exactly 15 numeric digits (no letters or spaces).</span>
            </div>

            <div style="display:grid; grid-template-columns:1fr 1fr; gap:10px;">
              <div class="field">
                <label for="card_exp">Expiry Date (MM/YY)</label>
                <input type="text" name="card_expiry" id="card_exp" placeholder="MM/YY" maxlength="5">
              </div>
              <div class="field">
                <label for="card_cvv_inp">CVV (3 digits)</label>
                <input type="password" name="card_cvv" id="card_cvv_inp" placeholder="123" maxlength="3"
                       oninput="this.value = this.value.replace(/[^0-9]/g, '')">
              </div>
            </div>
          </div>

          <!-- EASYPAISA FORM (03XXXXXXXXX) -->
          <div id="ep-fields" style="display:none;">
            <div class="field">
              <label for="ep_phone">Easypaisa Mobile Number</label>
              <input type="text" name="easypaisa_num" id="ep_phone" placeholder="03XXXXXXXXX" maxlength="11"
                     oninput="this.value = this.value.replace(/[^0-9]/g, '')">
              <span style="font-size:11px; color:#64748b;">Enter 11-digit Pakistani mobile number (e.g. 03001234567).</span>
            </div>
          </div>

          <!-- JAZZCASH FORM (03XXXXXXXXX) -->
          <div id="jc-fields" style="display:none;">
            <div class="field">
              <label for="jc_phone">JazzCash Mobile Number</label>
              <input type="text" name="jazzcash_num" id="jc_phone" placeholder="03XXXXXXXXX" maxlength="11"
                     oninput="this.value = this.value.replace(/[^0-9]/g, '')">
              <span style="font-size:11px; color:#64748b;">Enter 11-digit Pakistani mobile number (e.g. 03001234567).</span>
            </div>
          </div>

          <!-- BANK TRANSFER FORM -->
          <div id="bank-fields" style="display:none;">
            <div class="field">
              <label for="g_bank_name">Bank Name</label>
              <input type="text" name="bank_name" id="g_bank_name" placeholder="e.g. HBL, Meezan, UBL">
            </div>
            <div class="field">
              <label for="g_bank_title">Account Title</label>
              <input type="text" name="account_title" id="g_bank_title" placeholder="Full name on bank account">
            </div>
            <div class="field">
              <label for="g_bank_acc">IBAN / Account Number</label>
              <input type="text" name="account_number" id="g_bank_acc" placeholder="PK00XXXX0000000000000000" maxlength="34">
              <span style="font-size:11px; color:#64748b;">Enter IBAN (24 chars) or account number (10-34 chars).</span>
            </div>
          </div>
        </div>

        <button type="submit" class="search-btn" style="width:100%; margin-top:16px;">
          Confirm &amp; Pay Now
        </button>
      </form>
    <?php else: ?>
      <div style="text-align:center; padding:20px 0;">
        <p style="color:var(--gray); margin-bottom:16px;">Please sign in to your Wayfare account to hire and pay for a tour guide.</p>
        <a href="signin.php" id="btn-signin-guide" class="search-btn" style="display:block; text-decoration:none; text-align:center;">Sign In to Continue &rarr;</a>
      </div>
    <?php endif; ?>
  </div>
</div>

<?php include __DIR__ . '/includes/footer_full.php'; ?>

<script>
function openGuideHireModal(id, name, city, fee) {
  const guideIdEl = document.getElementById('h-guide-id');
  const guideNameEl = document.getElementById('h-guide-name');
  const guideCityEl = document.getElementById('h-guide-city');
  const guideFeeEl = document.getElementById('h-guide-fee');
  const signInBtn = document.getElementById('btn-signin-guide');

  if (guideIdEl) guideIdEl.value = id;
  if (guideNameEl) guideNameEl.innerText = 'Hire ' + name;
  if (guideCityEl) guideCityEl.innerText = city;
  if (guideFeeEl) guideFeeEl.innerText = 'Rs ' + Number(fee).toLocaleString();
  if (signInBtn) signInBtn.href = 'signin.php?redirect=' + encodeURIComponent('guides.php?selected_guide_id=' + id);

  const modal = document.getElementById('hireModal');
  if (modal) modal.classList.add('active');
}

function closeHireModal() {
  const modal = document.getElementById('hireModal');
  if (modal) modal.classList.remove('active');
}

function togglePayTabs(method) {
  const tabCard = document.getElementById('tab-card');
  const tabEp = document.getElementById('tab-ep');
  const tabJc = document.getElementById('tab-jc');
  const tabBt = document.getElementById('tab-bt');
  const cardFields = document.getElementById('card-fields');
  const epFields = document.getElementById('ep-fields');
  const jcFields = document.getElementById('jc-fields');
  const bankFields = document.getElementById('bank-fields');

  [tabCard, tabEp, tabJc, tabBt].forEach(t => { if (t) { t.style.borderColor = '#e2e8f0'; t.classList.remove('active'); } });
  [cardFields, epFields, jcFields, bankFields].forEach(f => { if (f) f.style.display = 'none'; });

  if (method === 'Card') {
    if (tabCard) { tabCard.style.borderColor = 'var(--primary)'; tabCard.classList.add('active'); }
    if (cardFields) cardFields.style.display = 'block';
  } else if (method === 'Easypaisa') {
    if (tabEp) { tabEp.style.borderColor = 'var(--primary)'; tabEp.classList.add('active'); }
    if (epFields) epFields.style.display = 'block';
  } else if (method === 'JazzCash') {
    if (tabJc) { tabJc.style.borderColor = 'var(--primary)'; tabJc.classList.add('active'); }
    if (jcFields) jcFields.style.display = 'block';
  } else if (method === 'BankTransfer') {
    if (tabBt) { tabBt.style.borderColor = 'var(--primary)'; tabBt.classList.add('active'); }
    if (bankFields) bankFields.style.display = 'block';
  }
}

function validatePaymentClientSide() {
  const method = document.querySelector('input[name="payment_method"]:checked').value;
  if (method === 'Card') {
    const cardNum = document.getElementById('card_num').value.replace(/\s+/g, '');
    const cardExp = document.getElementById('card_exp').value.trim();
    const cardCvv = document.getElementById('card_cvv_inp').value.trim();

    if (!/^\d{15}$/.test(cardNum)) {
      alert('Card Number must be exactly 15 numeric digits.');
      return false;
    }
    if (!/^\d{3}$/.test(cardCvv)) {
      alert('CVV must be exactly 3 numeric digits.');
      return false;
    }
    if (!/^(0[1-9]|1[0-2])\/\d{2}$/.test(cardExp)) {
      alert('Expiry Date must be in MM/YY format (e.g. 12/28).');
      return false;
    }
  } else if (method === 'Easypaisa') {
    const epPhone = document.getElementById('ep_phone').value.trim();
    if (!/^03\d{9}$/.test(epPhone)) {
      alert('Easypaisa number must be an 11-digit mobile number starting with 03 (e.g. 03001234567).');
      return false;
    }
  } else if (method === 'JazzCash') {
    const jcPhone = document.getElementById('jc_phone').value.trim();
    if (!/^03\d{9}$/.test(jcPhone)) {
      alert('JazzCash number must be an 11-digit mobile number starting with 03 (e.g. 03001234567).');
      return false;
    }
  } else if (method === 'BankTransfer') {
    const bankName = document.getElementById('g_bank_name').value.trim();
    const bankTitle = document.getElementById('g_bank_title').value.trim();
    const bankAcc = document.getElementById('g_bank_acc').value.trim();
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
}

// Auto open modal if selected_guide_id in URL
<?php if ($selected_gid > 0): ?>
document.addEventListener('DOMContentLoaded', function() {
  <?php 
    $sgStmt = $pdo->prepare('SELECT * FROM guides WHERE id = :id');
    $sgStmt->execute(['id' => $selected_gid]);
    $sg = $sgStmt->fetch();
    if ($sg):
  ?>
    openGuideHireModal(<?= (int)$sg['id'] ?>, '<?= addslashes($sg['name']) ?>', '<?= addslashes($sg['city']) ?>', <?= (float)$sg['price'] ?>);
  <?php endif; ?>
});
<?php endif; ?>
</script>

</body>
</html>
