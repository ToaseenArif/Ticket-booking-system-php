<?php
/**
 * test-email.php
 * Development-only test mechanism for Symfony Mailer email delivery.
 *
 * SAFETY RULES:
 * - Only enabled when APP_ENV === 'development'
 * - Never exposes SMTP passwords or secrets
 * - Catches TransportExceptionInterface and general exceptions
 * - Logs detailed server-side error for developer diagnostics
 */

require_once __DIR__ . '/config.php';
require_once __DIR__ . '/includes/mailer.php';

use Symfony\Component\Mailer\Exception\TransportExceptionInterface;

if (defined('APP_ENV') && APP_ENV !== 'development') {
    http_response_code(403);
    echo '<h3 style="color:#ef4444;font-family:sans-serif;text-align:center;margin-top:50px;">403 Forbidden: Email test endpoint is disabled in production environment.</h3>';
    exit;
}

$recipient = trim($_POST['to_email'] ?? ($_GET['to'] ?? (defined('ADMIN_EMAIL') ? ADMIN_EMAIL : 'admin@wayfare.pk')));
$action    = $_POST['action'] ?? '';
$userNotice = '';
$noticeType = ''; // 'success' or 'error'

if ($_SERVER['REQUEST_METHOD'] === 'POST' && $action === 'send_test') {
    $toEmail = trim($_POST['to_email'] ?? '');

    if (!filter_var($toEmail, FILTER_VALIDATE_EMAIL)) {
        $userNotice = 'Please provide a valid recipient email address.';
        $noticeType = 'error';
    } else {
        $subject  = 'Wayfare Test Email';
        $htmlBody = '<div style="font-family:sans-serif;padding:24px;color:#0f172a;background:#f8fafc;border-radius:12px;border:1px solid #e2e8f0;">'
                  . '<h2 style="color:#10b981;margin-top:0;">Wayfare Test Email</h2>'
                  . '<p style="font-size:15px;line-height:1.6;color:#334155;">This is a test email from the Wayfare website.</p>'
                  . '<hr style="border:none;border-top:1px solid #cbd5e1;margin:20px 0;">'
                  . '<p style="color:#64748b;font-size:12px;">Dispatched via Symfony Mailer with TLS &bull; ' . date('Y-m-d H:i:s') . '</p>'
                  . '</div>';
        $textBody = "Wayfare Test Email\n\nThis is a test email from the Wayfare website.\n\nDispatched via Symfony Mailer with TLS on " . date('Y-m-d H:i:s');

        try {
            $result = sendEmail($toEmail, $subject, $htmlBody, $textBody);

            if ($result['success']) {
                $userNotice = 'Email sent successfully.';
                $noticeType = 'success';
            } else {
                $userNotice = 'Email could not be sent. Check the server log.';
                $noticeType = 'error';
            }
        } catch (TransportExceptionInterface $te) {
            log_mail_error("test-email.php (TransportException)", $te->getMessage());
            $userNotice = 'Email could not be sent. Check the server log.';
            $noticeType = 'error';
        } catch (\Throwable $e) {
            log_mail_error("test-email.php (General Exception)", $e->getMessage());
            $userNotice = 'Email could not be sent. Check the server log.';
            $noticeType = 'error';
        }
    }
}

$envStatus = get_mail_env_status();
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Symfony Mailer Test — Wayfare</title>
<style>
  * { box-sizing: border-box; }
  body { background: #0f172a; color: #f8fafc; font-family: -apple-system, BlinkMacSystemFont, 'Segoe UI', Roboto, sans-serif; display: flex; align-items: center; justify-content: center; min-height: 100vh; margin: 0; padding: 24px; }
  .card { background: #1e293b; border: 1px solid #334155; border-radius: 16px; padding: 36px; max-width: 540px; width: 100%; box-shadow: 0 20px 40px rgba(0,0,0,0.45); }
  .card-header { display: flex; justify-content: space-between; align-items: center; margin-bottom: 20px; }
  h2 { margin: 0; font-size: 22px; color: #38bdf8; display: flex; align-items: center; gap: 8px; }
  .badge { background: #0284c7; color: #fff; font-size: 11px; font-weight: 700; padding: 4px 10px; border-radius: 999px; text-transform: uppercase; letter-spacing: 0.5px; }
  .alert { padding: 14px 18px; border-radius: 10px; font-size: 14.5px; font-weight: 600; margin-bottom: 22px; display: flex; align-items: center; gap: 10px; }
  .alert-success { background: rgba(16,185,129,0.15); border: 1.5px solid #10b981; color: #34d399; }
  .alert-error { background: rgba(239,68,68,0.15); border: 1.5px solid #ef4444; color: #f87171; }
  .status-table { width: 100%; border-collapse: collapse; margin-bottom: 24px; font-size: 13.5px; }
  .status-table td { padding: 8px 0; border-bottom: 1px solid #334155; }
  .status-table td:first-child { color: #94a3b8; }
  .status-table td:last-child { text-align: right; color: #f1f5f9; font-weight: 600; font-family: ui-monospace, SFMono-Regular, monospace; }
  .status-ok { color: #34d399 !important; }
  .status-warn { color: #fbbf24 !important; }
  .form-group { margin-bottom: 18px; }
  label { display: block; font-size: 13px; color: #cbd5e1; margin-bottom: 6px; font-weight: 600; }
  input[type="email"] { width: 100%; background: #0f172a; border: 1.5px solid #475569; color: #fff; padding: 12px 14px; border-radius: 8px; font-size: 14px; outline: none; transition: border-color 0.2s; }
  input[type="email"]:focus { border-color: #38bdf8; }
  .btn-submit { width: 100%; background: #10b981; color: #fff; font-weight: 700; border: none; padding: 13px; border-radius: 8px; cursor: pointer; font-size: 15px; transition: background 0.2s; }
  .btn-submit:hover { background: #059669; }
  .helper-text { font-size: 12px; color: #64748b; margin-top: 20px; line-height: 1.5; text-align: center; }
</style>
</head>
<body>

<div class="card">
  <div class="card-header">
    <h2>✉️ Symfony Mailer Test</h2>
    <span class="badge"><?= htmlspecialchars($envStatus['APP_ENV']) ?></span>
  </div>

  <?php if ($userNotice): ?>
    <div class="alert <?= $noticeType === 'success' ? 'alert-success' : 'alert-error' ?>">
      <?= $noticeType === 'success' ? '✓' : '✗' ?> <?= htmlspecialchars($userNotice) ?>
    </div>
  <?php endif; ?>

  <table class="status-table">
    <tr><td>PHP OpenSSL:</td><td class="status-ok"><?= htmlspecialchars($envStatus['OPENSSL']) ?></td></tr>
    <tr><td>SMTP Host:</td><td><?= htmlspecialchars($envStatus['MAIL_HOST']) ?></td></tr>
    <tr><td>SMTP Port:</td><td><?= htmlspecialchars($envStatus['MAIL_PORT']) ?> (TLS)</td></tr>
    <tr><td>MAIL_USERNAME:</td><td><?= htmlspecialchars($envStatus['MAIL_USERNAME']) ?></td></tr>
    <tr><td>MAIL_PASSWORD:</td><td class="<?= str_contains($envStatus['MAIL_PASSWORD'], 'SET') ? 'status-ok' : 'status-warn' ?>"><?= htmlspecialchars($envStatus['MAIL_PASSWORD']) ?></td></tr>
    <tr><td>MAIL_FROM:</td><td><?= htmlspecialchars($envStatus['MAIL_FROM']) ?></td></tr>
  </table>

  <form method="post" action="test-email.php">
    <input type="hidden" name="action" value="send_test">
    <div class="form-group">
      <label for="to_email">Recipient Email Address:</label>
      <input type="email" name="to_email" id="to_email" required placeholder="recipient@example.com" value="<?= htmlspecialchars($recipient) ?>">
    </div>
    <button type="submit" class="btn-submit">Send Test Email via Symfony Mailer</button>
  </form>

  <p class="helper-text">
    Credentials are read from <code>.env</code> file or environment variables.<br>
    To configure Gmail SMTP, put your Gmail and 16-character App Password into <code>.env</code>.
  </p>
</div>

</body>
</html>
