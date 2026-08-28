<?php
require_once __DIR__ . '/config.php';

if (is_logged_in()) {
    header('Location: index.php');
    exit;
}

$error_message   = '';
$success_message = '';
$email_value     = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $email_value = trim($_POST['email'] ?? '');

    if ($email_value === '') {
        $error_message = 'Please enter your registered email address.';
    } elseif (!filter_var($email_value, FILTER_VALIDATE_EMAIL)) {
        $error_message = 'Please enter a valid email address.';
    } else {
        // Check if user exists with this email
        $stmt = $pdo->prepare('SELECT id, name FROM users WHERE email = :email');
        $stmt->execute(['email' => $email_value]);
        $user = $stmt->fetch();

        if ($user) {
            // Generate secure random token and expiration time (1 hour)
            $token      = bin2hex(random_bytes(32));
            $expires_at = date('Y-m-d H:i:s', time() + 3600);

            // Clean up any older reset requests for this email
            $cleanup = $pdo->prepare('DELETE FROM password_resets WHERE email = :email');
            $cleanup->execute(['email' => $email_value]);

            // Save reset token
            $insert = $pdo->prepare(
                'INSERT INTO password_resets (email, token, expires_at) VALUES (:email, :token, :expires_at)'
            );
            $insert->execute([
                'email'      => $email_value,
                'token'      => $token,
                'expires_at' => $expires_at,
            ]);

            // Build full reset link URL using APP_URL
            require_once __DIR__ . '/includes/mailer.php';
            $baseUrl = rtrim(defined('APP_URL') ? APP_URL : ((!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off' ? 'https://' : 'http://') . ($_SERVER['HTTP_HOST'] ?? '127.0.0.1:8000')), '/');
            $reset_url = $baseUrl . '/reset-password.php?token=' . urlencode($token);

            // Send password reset email via Symfony Mailer
            sendPasswordResetEmail($email_value, $user['name'], $reset_url);
        }

        // Generic security message (prevents account enumeration)
        $success_message = 'If an account exists with ' . h($email_value) . ', a password reset link has been dispatched to your email. Please check your inbox.';
    }
}

$full_nav = false;
$page_title = 'Forgot Password — Wayfare';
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

<section class="auth-wrap">
  <div class="auth-card">
    <p class="eyebrow">Account Recovery</p>
    <h1 class="auth-title">Forgot password</h1>
    <p class="auth-sub">Enter the email address registered with your account, and we'll send you a password reset link.</p>

    <?php if ($success_message): ?>
      <div class="alert-box alert-success">
        <p style="margin:0; font-weight:600;"><?= $success_message ?></p>
      </div>
    <?php endif; ?>

    <?php if ($error_message): ?>
      <div class="alert-box alert-error">
        <?= h($error_message) ?>
      </div>
    <?php endif; ?>

    <form method="post" action="forgot-password.php">
      <div class="field">
        <label for="reset-email">Registered Email Address</label>
        <input type="email" name="email" id="reset-email" placeholder="you@example.com" value="<?= h($email_value) ?>" required autofocus>
      </div>

      <button type="submit" class="search-btn" style="margin-top:12px;">Send reset link</button>
    </form>

    <div class="auth-footer" style="margin-top:24px; text-align:center;">
      <p style="font-size:14px; margin:0;">
        Remembered your password? <a href="signin.php">Back to Sign in</a>
      </p>
    </div>
  </div>
</section>

<?php include __DIR__ . '/includes/footer_simple.php'; ?>

</body>
</html>
