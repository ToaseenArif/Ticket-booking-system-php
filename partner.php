<?php
require_once __DIR__ . '/config.php';

$error = '';
$success = '';
$values = ['business' => '', 'contact' => '', 'email' => '', 'type' => 'Bus operator', 'message' => ''];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $values['business'] = trim($_POST['p_business'] ?? '');
    $values['contact']  = trim($_POST['p_contact'] ?? '');
    $values['email']    = trim($_POST['p_email'] ?? '');
    $values['type']     = trim($_POST['p_type'] ?? 'Bus operator');
    $values['message']  = trim($_POST['p_message'] ?? '');

    if ($values['business'] === '' || $values['contact'] === '' || $values['email'] === '' || $values['message'] === '') {
        $error = 'Please fill in every field before submitting.';
    } elseif (!filter_var($values['email'], FILTER_VALIDATE_EMAIL)) {
        $error = 'Please enter a valid email address.';
    } else {
        $stmt = $pdo->prepare(
            'INSERT INTO partners (business_name, contact_person, email, service_type, message, status)
             VALUES (:business, :contact, :email, :type, :message, "Pending")'
        );
        $stmt->execute([
            'business' => $values['business'],
            'contact'  => $values['contact'],
            'email'    => $values['email'],
            'type'     => $values['type'],
            'message'  => $values['message'],
        ]);

        // Send partner confirmation email via Symfony Mailer
        require_once __DIR__ . '/includes/mailer.php';
        $partnerData = [
            'business_name'  => $values['business'],
            'contact_person' => $values['contact'],
            'email'          => $values['email'],
            'service_type'   => $values['type'],
            'message'        => $values['message'],
        ];

        $mailRes = sendPartnerApplicationConfirmation($partnerData);

        // Optional admin alert
        sendAdminNotification(
            'New Partner Application: ' . $values['business'],
            '<p>A new partner application has been submitted by <strong>' . htmlspecialchars($values['contact']) . '</strong> for <strong>' . htmlspecialchars($values['business']) . '</strong> (' . htmlspecialchars($values['type']) . ').</p><p>Review this application in the <a href="http://localhost:8000/admin/partners.php">Admin Panel</a>.</p>'
        );

        if ($mailRes['success']) {
            $success = 'Application submitted successfully! A confirmation email has been sent to ' . h($values['email']) . '. Your partnership request for "' . h($values['business']) . '" is currently Pending Review.';
        } else {
            $success = 'Application submitted successfully! Your partnership request for "' . h($values['business']) . '" is currently Pending Review. Our team will contact you at ' . h($values['email']) . '.';
        }

        $values = ['business' => '', 'contact' => '', 'email' => '', 'type' => 'Bus operator', 'message' => ''];
    }
}

$full_nav = false;
$page_title = 'Become a Partner — Wayfare';
$service_types = ['Bus operator', 'Train operator', 'Airline', 'Event organiser'];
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
    <p class="eyebrow">Grow with Wayfare</p>
    <h2>Become a partner</h2>
    <p class="section-text">List your buses, trains, flights, or events on Wayfare and reach millions of travellers searching for tickets every month.</p>
  </div>
</section>

<section class="section" style="padding-top:0">
  <div class="grid-3">
    <div class="card">
      <div class="step-number">01</div>
      <h3>Reach more travellers</h3>
      <p>Get discovered by 2.4M+ people already booking on Wayfare every month.</p>
    </div>
    <div class="card">
      <div class="step-number">02</div>
      <h3>Fast, reliable payouts</h3>
      <p>Earnings settle weekly straight to your bank account, tracked in a simple dashboard.</p>
    </div>
    <div class="card">
      <div class="step-number">03</div>
      <h3>Dedicated support</h3>
      <p>A partner success manager helps you onboard and list your routes in under 48 hours.</p>
    </div>
  </div>
</section>

<section class="auth-wrap" style="min-height:auto; padding-top:0;">
  <div class="auth-card" style="max-width:520px;">
    <p class="auth-title">Apply to partner with us</p>
    <p class="auth-sub">Tell us about your business and we'll get back to you within 2 business days.</p>

    <?php if ($success): ?>
      <p style="color:seagreen;font-weight:600;margin-bottom:16px;"><?= h($success) ?></p>
    <?php endif; ?>
    <?php if ($error): ?>
      <p style="color:firebrick;font-weight:600;margin-bottom:16px;"><?= h($error) ?></p>
    <?php endif; ?>

    <form id="partner-form" method="post" action="partner.php">
      <div class="field">
        <label for="p-business">Business name</label>
        <input type="text" name="p_business" id="p-business" placeholder="e.g. Skyways Travels" value="<?= h($values['business']) ?>">
      </div>
      <div class="field">
        <label for="p-contact">Contact person</label>
        <input type="text" name="p_contact" id="p-contact" placeholder="Your full name" value="<?= h($values['contact']) ?>">
      </div>
      <div class="field">
        <label for="p-email">Email address</label>
        <input type="email" name="p_email" id="p-email" placeholder="you@business.com" value="<?= h($values['email']) ?>">
      </div>
      <div class="field">
        <label for="p-type">Service type</label>
        <select name="p_type" id="p-type">
          <?php foreach ($service_types as $option): ?>
            <option <?= $values['type'] === $option ? 'selected' : '' ?>><?= h($option) ?></option>
          <?php endforeach; ?>
        </select>
      </div>
      <div class="field">
        <label for="p-message">Tell us about your business</label>
        <input type="text" name="p_message" id="p-message" placeholder="Routes, fleet size, cities you serve..." value="<?= h($values['message']) ?>">
      </div>

      <button type="submit" class="search-btn">Submit application</button>
    </form>
  </div>
</section>

<?php include __DIR__ . '/includes/footer_simple.php'; ?>

</body>
</html>
