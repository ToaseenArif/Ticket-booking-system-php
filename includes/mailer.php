<?php
/**
 * includes/mailer.php
 * Central Email Service for Wayfare using Symfony Mailer & SMTP.
 */

// Load Composer PSR-4 Autoloading
require_once __DIR__ . '/../vendor/autoload.php';

// Load SMTP & Environment Configuration
require_once __DIR__ . '/../mail_config.php';

use Symfony\Component\Mailer\Mailer;
use Symfony\Component\Mailer\Transport;
use Symfony\Component\Mailer\Transport\TransportInterface;
use Symfony\Component\Mailer\Transport\Smtp\EsmtpTransport;
use Symfony\Component\Mime\Email;
use Symfony\Component\Mime\Address;

/**
 * Log mail activity safely without disclosing passwords, tokens, or cards.
 */
function log_mail_error(string $context, string $errorMessage): void {
    $timestamp = date('Y-m-d H:i:s');
    $safeError = preg_replace('/(password|pass|secret|token)=([^\s&]+)/i', '$1=***', $errorMessage);
    $logLine = "[$timestamp] [ERROR] [$context] $safeError" . PHP_EOL;
    @file_put_contents(MAIL_LOG_FILE, $logLine, FILE_APPEND | LOCK_EX);
}

/**
 * Create and configure Symfony Mailer Transport.
 */
function create_wayfare_transport(): TransportInterface {
    $host = MAIL_HOST;
    $port = (int)MAIL_PORT;
    $user = MAIL_USERNAME;
    $pass = MAIL_PASSWORD;
    $tls  = ($port === 465);

    $transport = new EsmtpTransport($host, $port, $tls);
    if ($user !== '') {
        $transport->setUsername($user);
    }
    if ($pass !== '') {
        $transport->setPassword($pass);
    }

    return $transport;
}

/**
 * Core Reusable Email Sender using Symfony Mailer.
 *
 * @param string|Address|array $to Single email, Address object, or array of recipients
 * @param string $subject Email subject line
 * @param string $htmlBody HTML content
 * @param string|null $textBody Plain text fallback
 * @return array ['success' => bool, 'error' => ?string, 'message_id' => ?string]
 */
function sendEmail($to, string $subject, string $htmlBody, ?string $textBody = null): array {
    try {
        $fromEmail = (MAIL_USERNAME && str_contains(MAIL_USERNAME, '@') && MAIL_USERNAME !== 'your-email@gmail.com') 
            ? MAIL_USERNAME 
            : MAIL_FROM;
        $fromAddress = new Address($fromEmail, MAIL_FROM_NAME);

        $email = (new Email())
            ->from($fromAddress)
            ->subject($subject)
            ->html($htmlBody);

        // Add reply-to
        $email->replyTo(new Address(MAIL_FROM, MAIL_FROM_NAME));

        // Add recipients
        if (is_array($to)) {
            foreach ($to as $recipient) {
                $email->addTo(Address::create($recipient));
            }
        } else {
            $email->to(Address::create($to));
        }

        // Add text fallback
        if ($textBody !== null) {
            $email->text($textBody);
        } else {
            $email->text(strip_tags($htmlBody));
        }

        // Send via Symfony Mailer
        $transport = create_wayfare_transport();
        $mailer = new Mailer($transport);
        $mailer->send($email);

        return [
            'success'    => true,
            'error'      => null,
            'message_id' => bin2hex(random_bytes(8)),
        ];
    } catch (\Throwable $e) {
        $recipientStr = is_array($to) ? implode(', ', $to) : (string)$to;
        log_mail_error("sendEmail ($recipientStr | Subject: $subject)", $e->getMessage());
        return [
            'success'    => false,
            'error'      => $e->getMessage(),
            'message_id' => null,
        ];
    }
}

/**
 * Base Responsive HTML Email Layout for Wayfare
 */
function build_wayfare_email_template(string $title, string $preheader, string $contentHtml): string {
    $currentYear = date('Y');
    $appUrl = rtrim(defined('APP_URL') ? APP_URL : 'http://127.0.0.1:8000', '/');

    return <<<HTML
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>{$title}</title>
<style>
  body { margin: 0; padding: 0; background-color: #0f172a; font-family: -apple-system, BlinkMacSystemFont, 'Segoe UI', Roboto, Helvetica, Arial, sans-serif; color: #1e293b; }
  .email-wrapper { width: 100%; background-color: #0f172a; padding: 32px 16px; box-sizing: border-box; }
  .email-card { max-width: 600px; margin: 0 auto; background: #ffffff; border-radius: 16px; overflow: hidden; box-shadow: 0 10px 25px rgba(0,0,0,0.25); }
  .email-header { background: linear-gradient(135deg, #0f172a 0%, #1e293b 100%); padding: 32px 28px; text-align: center; border-bottom: 3px solid #10b981; }
  .brand-logo { font-size: 26px; font-weight: 900; color: #ffffff; letter-spacing: 1px; text-transform: uppercase; margin: 0; }
  .brand-logo span { color: #10b981; }
  .brand-tagline { color: #94a3b8; font-size: 13px; margin-top: 4px; font-weight: 500; }
  .email-body { padding: 36px 32px; }
  .email-title { font-size: 22px; font-weight: 800; color: #0f172a; margin: 0 0 16px 0; }
  .email-text { font-size: 15px; line-height: 1.6; color: #334155; margin: 0 0 20px 0; }
  .info-box { background: #f8fafc; border: 1px solid #e2e8f0; border-radius: 12px; padding: 20px; margin: 24px 0; }
  .btn-primary { display: inline-block; background: #10b981; color: #ffffff !important; font-weight: 700; font-size: 15px; padding: 14px 28px; text-decoration: none; border-radius: 10px; margin: 16px 0; text-align: center; }
  .policy-box { background: #eff6ff; border-left: 4px solid #3b82f6; padding: 14px 18px; border-radius: 6px; font-size: 13px; color: #1e40af; line-height: 1.5; margin: 20px 0; }
  .email-footer { background: #f1f5f9; padding: 24px 32px; text-align: center; font-size: 12px; color: #64748b; border-top: 1px solid #e2e8f0; }
  .email-footer a { color: #10b981; text-decoration: none; font-weight: 600; }
</style>
</head>
<body>
<div class="email-wrapper">
  <div style="display:none;font-size:1px;color:#333333;line-height:1px;max-height:0px;max-width:0px;opacity:0;overflow:hidden;">
    {$preheader}
  </div>
  <div class="email-card">
    <div class="email-header">
      <h1 class="brand-logo">WAY<span>FARE</span></h1>
      <div class="brand-tagline">Smart Travel, Attractions &amp; Event Platform</div>
    </div>
    <div class="email-body">
      {$contentHtml}
    </div>
    <div class="email-footer">
      <p style="margin:0 0 6px 0;">&copy; {$currentYear} Wayfare Tickets Ltd. All rights reserved.</p>
      <p style="margin:0;">Need help? Contact 24/7 support at <a href="mailto:support@wayfare.pk">support@wayfare.pk</a></p>
    </div>
  </div>
</div>
</body>
</html>
HTML;
}

/**
 * 1. Send Newsletter Welcome / Confirmation Email
 */
function sendNewsletterConfirmation(string $email): array {
    $subject = 'Welcome to Wayfare Newsletter';
    $appUrl  = rtrim(defined('APP_URL') ? APP_URL : 'http://127.0.0.1:8000', '/');

    $content = <<<HTML
<h2 class="email-title">Welcome to Wayfare Newsletter 🎉</h2>
<p class="email-text">Hello,</p>
<p class="email-text">Thank you for subscribing to the Wayfare newsletter.</p>
<p class="email-text">You will receive updates about travel, attractions, events and special offers.</p>
<div class="info-box">
  <table style="width:100%; border-collapse:collapse;">
    <tr><td style="padding:6px 0; color:#64748b; font-size:14px;">Subscriber Email:</td><td style="padding:6px 0; font-weight:700; text-align:right; font-size:14px; color:#0f172a;">{$email}</td></tr>
    <tr><td style="padding:6px 0; color:#64748b; font-size:14px;">Status:</td><td style="padding:6px 0; font-weight:700; text-align:right; font-size:14px; color:#10b981;">✓ Active Subscriber</td></tr>
  </table>
</div>
<div style="text-align:center;">
  <a href="{$appUrl}/index.php" class="btn-primary">Explore Travel &amp; Sights &rarr;</a>
</div>
<p class="email-text" style="margin-top:20px;">Thank you,<br><strong>Wayfare Team</strong></p>
HTML;

    $html = build_wayfare_email_template($subject, 'Thank you for subscribing to the Wayfare newsletter.', $content);
    $text = "Hello,\n\nThank you for subscribing to the Wayfare newsletter.\n\nYou will receive updates about travel, attractions, events and special offers.\n\nThank you,\nWayfare Team";

    return sendEmail($email, $subject, $html, $text);
}

/**
 * 2. Send Booking / Ticket Confirmation Email (Transport, Events, or Guides)
 */
function sendBookingConfirmation(array $details, string $userEmail, string $userName): array {
    $bookingRef    = htmlspecialchars($details['ref_code'] ?? 'WF-TICKET');
    $type          = htmlspecialchars(ucfirst($details['type'] ?? 'Transport'));
    $titleOrRoute  = htmlspecialchars($details['title_or_route'] ?? 'Journey');
    $operatorVenue = htmlspecialchars($details['operator_or_venue'] ?? 'Wayfare Partner');
    $travelDate    = htmlspecialchars($details['date'] ?? date('Y-m-d'));
    $seatOrQty     = htmlspecialchars($details['seat_or_qty'] ?? 'Standard');
    $totalAmount   = number_format((float)($details['total_amount'] ?? 0));
    $paymentMethod = htmlspecialchars($details['payment_method'] ?? 'Card');
    $ticketUrl     = htmlspecialchars($details['ticket_url'] ?? '#');
    $refundAmount  = number_format(round(((float)($details['total_amount'] ?? 0)) * 0.70, 2));

    $subject = "Wayfare Booking Confirmed — {$bookingRef}";

    $guideHtml = '';
    if (!empty($details['guide_name'])) {
        $guideName = htmlspecialchars($details['guide_name']);
        $guideFee  = number_format((float)($details['guide_fee'] ?? 0));
        $guideHtml = "<tr><td style=\"padding:7px 0; color:#64748b; font-size:14px;\">Tour Guide:</td><td style=\"padding:7px 0; font-weight:700; text-align:right; font-size:14px; color:#0f172a;\">{$guideName} (+Rs {$guideFee})</td></tr>";
    }

    $content = <<<HTML
<h2 class="email-title">Your Booking is Confirmed! 🎫</h2>
<p class="email-text">Hello <strong>{$userName}</strong>,</p>
<p class="email-text">Great news! Your booking has been successfully processed and confirmed. Below is your official reservation summary.</p>

<div class="info-box">
  <table style="width:100%; border-collapse:collapse;">
    <tr><td style="padding:7px 0; color:#64748b; font-size:14px;">Booking Reference:</td><td style="padding:7px 0; font-weight:800; font-family:monospace; text-align:right; font-size:15px; color:#10b981;">{$bookingRef}</td></tr>
    <tr><td style="padding:7px 0; color:#64748b; font-size:14px;">Booking Type:</td><td style="padding:7px 0; font-weight:700; text-align:right; font-size:14px; color:#0f172a;">{$type}</td></tr>
    <tr><td style="padding:7px 0; color:#64748b; font-size:14px;">Journey / Item:</td><td style="padding:7px 0; font-weight:700; text-align:right; font-size:14px; color:#0f172a;">{$titleOrRoute}</td></tr>
    <tr><td style="padding:7px 0; color:#64748b; font-size:14px;">Operator / Venue:</td><td style="padding:7px 0; font-weight:600; text-align:right; font-size:14px; color:#475569;">{$operatorVenue}</td></tr>
    <tr><td style="padding:7px 0; color:#64748b; font-size:14px;">Date / Schedule:</td><td style="padding:7px 0; font-weight:700; text-align:right; font-size:14px; color:#0f172a;">{$travelDate}</td></tr>
    <tr><td style="padding:7px 0; color:#64748b; font-size:14px;">Seat(s) / Quantity:</td><td style="padding:7px 0; font-weight:700; text-align:right; font-size:14px; color:#0f172a;">{$seatOrQty}</td></tr>
    {$guideHtml}
    <tr><td style="padding:7px 0; color:#64748b; font-size:14px;">Payment Method:</td><td style="padding:7px 0; font-weight:600; text-align:right; font-size:14px; color:#475569;">{$paymentMethod}</td></tr>
    <tr><td style="padding:7px 0; color:#64748b; font-size:14px;">Payment Status:</td><td style="padding:7px 0; font-weight:700; text-align:right; font-size:14px; color:#10b981;">✓ Paid &amp; Confirmed</td></tr>
    <tr style="border-top:2px solid #cbd5e1;"><td style="padding:9px 0; font-weight:800; font-size:16px; color:#0f172a;">Total Amount:</td><td style="padding:9px 0; font-weight:900; text-align:right; font-size:18px; color:#10b981;">Rs {$totalAmount}</td></tr>
  </table>
</div>

<div class="policy-box">
  <strong>Wayfare Cancellation &amp; Refund Guarantee:</strong><br>
  You can manage or cancel this booking anytime from your account. In accordance with policy, a 30% fee is deducted and <strong>70% (Rs {$refundAmount})</strong> is refunded back to your {$paymentMethod}.
</div>

<div style="text-align:center;">
  <a href="{$ticketUrl}" class="btn-primary">View E-Ticket / Digital Pass &rarr;</a>
</div>
HTML;

    $html = build_wayfare_email_template($subject, "Your Wayfare booking {$bookingRef} is confirmed.", $content);
    $text = "Wayfare Booking Confirmed\n\nBooking Reference: {$bookingRef}\nCustomer Name: {$userName}\nType: {$type}\nJourney/Item: {$titleOrRoute}\nDate: {$travelDate}\nSeats/Qty: {$seatOrQty}\nTotal Amount: Rs {$totalAmount}\nPayment Method: {$paymentMethod}\nStatus: Paid & Confirmed\n\nView Ticket: {$ticketUrl}\n\nThank you,\nWayfare Team";

    return sendEmail($userEmail, $subject, $html, $text);
}

/**
 * 3. Send Password Reset Link Email
 */
function sendPasswordResetEmail(string $userEmail, string $userName, string $resetUrl): array {
    $subject = 'Wayfare Password Reset';

    $content = <<<HTML
<h2 class="email-title">Password Reset Request 🔐</h2>
<p class="email-text">Hello,</p>
<p class="email-text">We received a request to reset your Wayfare password.</p>
<p class="email-text">Click the button below to create a new password.</p>

<div style="text-align:center; margin: 28px 0;">
  <a href="{$resetUrl}" class="btn-primary">Reset Password &rarr;</a>
</div>

<p class="email-text" style="font-size:13px; color:#64748b;">
  If the button above does not work, copy and paste the following link into your browser:<br>
  <a href="{$resetUrl}" style="color:#10b981; word-break:break-all;">{$resetUrl}</a>
</p>

<p class="email-text" style="font-size:13px; color:#64748b;">
  This link will expire after a limited period (1 hour).
</p>

<div class="policy-box" style="background:#fef2f2; border-left-color:#ef4444; color:#991b1b;">
  <strong>Didn't request this?</strong><br>
  If you did not request this, you can safely ignore this email. Your password will remain unchanged.
</div>

<p class="email-text" style="margin-top:20px;">Thank you,<br><strong>Wayfare Team</strong></p>
HTML;

    $html = build_wayfare_email_template($subject, 'Instructions to reset your Wayfare account password.', $content);
    $text = "Hello,\n\nWe received a request to reset your Wayfare password.\n\nClick the link below to create a new password:\n{$resetUrl}\n\nThis link will expire after a limited period.\n\nIf you did not request this, you can safely ignore this email.\n\nThank you,\nWayfare Team";

    return sendEmail($userEmail, $subject, $html, $text);
}

/**
 * 4. Send Partner Application Confirmation Email
 */
function sendPartnerApplicationConfirmation(array $partnerData): array {
    $subject     = 'Wayfare Partner Application Received';
    $bizName     = htmlspecialchars($partnerData['business_name'] ?? 'Your Business');
    $contactName = htmlspecialchars($partnerData['contact_person'] ?? 'Partner');
    $serviceType = htmlspecialchars($partnerData['service_type'] ?? 'Travel Provider');
    $email       = $partnerData['email'] ?? '';

    $content = <<<HTML
<h2 class="email-title">Partner Application Received 🤝</h2>
<p class="email-text">Hello,</p>
<p class="email-text">We have received your Wayfare partner application.</p>
<p class="email-text">Your application is currently under review.</p>

<div class="info-box">
  <table style="width:100%; border-collapse:collapse;">
    <tr><td style="padding:6px 0; color:#64748b; font-size:14px;">Business / Company:</td><td style="padding:6px 0; font-weight:700; text-align:right; font-size:14px; color:#0f172a;">{$bizName}</td></tr>
    <tr><td style="padding:6px 0; color:#64748b; font-size:14px;">Contact Person:</td><td style="padding:6px 0; font-weight:700; text-align:right; font-size:14px; color:#0f172a;">{$contactName}</td></tr>
    <tr><td style="padding:6px 0; color:#64748b; font-size:14px;">Service Type:</td><td style="padding:6px 0; font-weight:700; text-align:right; font-size:14px; color:#0f172a;">{$serviceType}</td></tr>
    <tr><td style="padding:6px 0; color:#64748b; font-size:14px;">Application Status:</td><td style="padding:6px 0; font-weight:700; text-align:right; font-size:14px; color:#f59e0b;">⏳ Pending Review</td></tr>
  </table>
</div>

<p class="email-text">Our partnership team will review your fleet / service offerings and contact you shortly.</p>
<p class="email-text" style="margin-top:20px;">Thank you,<br><strong>Wayfare Team</strong></p>
HTML;

    $html = build_wayfare_email_template($subject, 'Your partner application has been received and is under review.', $content);
    $text = "Hello,\n\nWe have received your Wayfare partner application.\n\nYour application is currently under review.\n\nThank you,\nWayfare Team";

    return sendEmail($email, $subject, $html, $text);
}

/**
 * 5. Send User Registration / Welcome Email
 */
function sendRegistrationWelcomeEmail(string $userEmail, string $userName): array {
    $subject = 'Welcome to Wayfare — Your Travel Account is Ready 🎉';
    $appUrl  = rtrim(defined('APP_URL') ? APP_URL : 'http://127.0.0.1:8000', '/');
    $safeName = htmlspecialchars($userName);

    $content = <<<HTML
<h2 class="email-title">Welcome to Wayfare, {$safeName}! 🎉</h2>
<p class="email-text">Your Wayfare account has been successfully created. You can now effortlessly search and book:</p>

<div class="info-box">
  <ul style="margin:0; padding-left:20px; color:#334155; line-height:1.8; font-size:14px;">
    <li>🚌 <strong>Intercity Buses</strong> (Faisal Movers, Daewoo, Sania Express)</li>
    <li>🚆 <strong>Express Trains</strong> (Green Line, Tezgam, Karakoram Express)</li>
    <li>✈️ <strong>Domestic Flights</strong> (PIA, Airblue, SereneAir, Fly Jinnah)</li>
    <li>🎫 <strong>Events &amp; Concerts</strong> with instant digital QR passes</li>
    <li>🏔️ <strong>Tourist Attractions</strong> across Pakistan with GPS coordinates</li>
    <li>🧭 <strong>Certified Local Tour Guides</strong> for customized expeditions</li>
  </ul>
</div>

<div style="text-align:center; margin: 24px 0;">
  <a href="{$appUrl}/signin.php" class="btn-primary">Sign in to Your Account &rarr;</a>
</div>

<p class="email-text" style="margin-top:20px;">Thank you,<br><strong>Wayfare Team</strong></p>
HTML;

    $html = build_wayfare_email_template($subject, "Welcome to Wayfare, {$safeName}!", $content);
    $text = "Welcome to Wayfare, {$userName}!\n\nYour account is now ready.\nSign in at: {$appUrl}/signin.php\n\nThank you,\nWayfare Team";

    return sendEmail($userEmail, $subject, $html, $text);
}

/**
 * 6. Send Admin Newsletter Broadcast to Subscribers
 */
function sendNewsletterBroadcast(string $subject, string $title, string $content, ?string $imagePath, array $subscribers): array {
    $appUrl = rtrim(defined('APP_URL') ? APP_URL : 'http://127.0.0.1:8000', '/');
    $safeTitle = htmlspecialchars($title);
    $formattedBody = nl2br(htmlspecialchars($content));

    $imgHtml = '';
    if (!empty($imagePath)) {
        $imgUrl = str_starts_with($imagePath, 'http') ? $imagePath : ($appUrl . '/' . ltrim($imagePath, '/'));
        $imgHtml = '<div style="margin-bottom:20px; text-align:center; border-radius:12px; overflow:hidden;"><img src="' . htmlspecialchars($imgUrl) . '" alt="Newsletter Image" style="max-width:100%; height:auto; display:block; border-radius:12px;"></div>';
    }

    $bodyHtml = <<<HTML
{$imgHtml}
<h2 class="email-title">{$safeTitle}</h2>
<div class="email-text" style="line-height:1.7;">
  {$formattedBody}
</div>

<div style="text-align:center; margin: 28px 0;">
  <a href="{$appUrl}/index.php" class="btn-primary">Explore on Wayfare &rarr;</a>
</div>

<p class="email-text" style="font-size:12px; color:#64748b; border-top:1px solid #e2e8f0; padding-top:14px; margin-top:24px;">
  You are receiving this email because you subscribed to updates on Wayfare.
</p>
HTML;

    $html = build_wayfare_email_template($subject, $title, $bodyHtml);
    $text = "{$title}\n\n{$content}\n\nVisit: {$appUrl}\n\nWayfare Team";

    $sentCount = 0;
    $failCount = 0;
    $errors = [];

    foreach ($subscribers as $subscriberEmail) {
        $subscriberEmail = trim($subscriberEmail);
        if (!filter_var($subscriberEmail, FILTER_VALIDATE_EMAIL)) {
            continue;
        }

        $res = sendEmail($subscriberEmail, $subject, $html, $text);
        if ($res['success']) {
            $sentCount++;
        } else {
            $failCount++;
            $errors[] = $subscriberEmail . ': ' . $res['error'];
        }
    }

    return [
        'sent_count'   => $sentCount,
        'failed_count' => $failCount,
        'errors'       => $errors,
    ];
}
