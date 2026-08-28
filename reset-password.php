<?php
require_once __DIR__ . '/config.php';

if (is_logged_in()) {
    header('Location: index.php');
    exit;
}

$token = trim($_GET['token'] ?? $_POST['token'] ?? '');
$error_message = '';
$success_message = '';
$is_token_valid = false;
$user_email = '';

// Eye icon SVG
$eye_svg = '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M1 12s4-8 11-8 11 8 11 8-4 8-11 8-11-8-11-8z"></path><circle cx="12" cy="12" r="3"></circle></svg>';

if ($token === '') {
    $error_message = 'No reset token provided. Please request a password reset link.';
} else {
    // Check token in database
    $stmt = $pdo->prepare(
        'SELECT id, email, expires_at FROM password_resets WHERE token = :token'
    );
    $stmt->execute(['token' => $token]);
    $resetRecord = $stmt->fetch();

    if (!$resetRecord) {
        $error_message = 'This password reset link is invalid or has already been used. Please request a new one.';
    } elseif (strtotime($resetRecord['expires_at']) < time()) {
        $error_message = 'This password reset link has expired. Password reset links are valid for 1 hour only.';
        // Clean up expired token
        $del = $pdo->prepare('DELETE FROM password_resets WHERE token = :token');
        $del->execute(['token' => $token]);
    } else {
        $is_token_valid = true;
        $user_email     = $resetRecord['email'];
    }
}

// Handle password update
if ($_SERVER['REQUEST_METHOD'] === 'POST' && $is_token_valid) {
    $password = trim($_POST['password'] ?? '');
    $confirm  = trim($_POST['confirm_password'] ?? '');

    if ($password === '' || $confirm === '') {
        $error_message = 'Please fill in both password fields.';
    } elseif (strlen($password) < 6) {
        $error_message = 'Password must be at least 6 characters long.';
    } elseif ($password !== $confirm) {
        $error_message = 'Passwords do not match. Please re-enter them carefully.';
    } else {
        // Hash the new password and update user record
        $hash = password_hash($password, PASSWORD_DEFAULT);
        $update = $pdo->prepare('UPDATE users SET password_hash = :hash WHERE email = :email');
        $update->execute([
            'hash'  => $hash,
            'email' => $user_email,
        ]);

        // Delete used token from password_resets
        $del = $pdo->prepare('DELETE FROM password_resets WHERE token = :token');
        $del->execute(['token' => $token]);

        // Set session success or redirect
        header('Location: signin.php?reset=success');
        exit;
    }
}

$full_nav = false;
$page_title = 'Reset Password — Wayfare';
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
    <p class="eyebrow">Account Security</p>
    <h1 class="auth-title">Reset password</h1>

    <?php if ($is_token_valid): ?>
      <p class="auth-sub">Enter a new secure password for <strong><?= h($user_email) ?></strong>.</p>
    <?php endif; ?>

    <?php if ($error_message): ?>
      <div class="alert-box alert-error">
        <p style="margin:0;"><?= h($error_message) ?></p>
      </div>
    <?php endif; ?>

    <?php if ($is_token_valid): ?>
      <form method="post" action="reset-password.php?token=<?= urlencode($token) ?>">
        <input type="hidden" name="token" value="<?= h($token) ?>">

        <div class="field">
          <label for="new-password">New Password</label>
          <div class="password-input-wrap">
            <input type="password" name="password" id="new-password" placeholder="At least 6 characters" required autofocus>
            <button type="button" class="password-toggle-btn" aria-label="Toggle password visibility" title="Show password">
              <?= $eye_svg ?>
            </button>
          </div>
        </div>

        <div class="field">
          <label for="confirm-password">Confirm New Password</label>
          <div class="password-input-wrap">
            <input type="password" name="confirm_password" id="confirm-password" placeholder="Re-enter your new password" required>
            <button type="button" class="password-toggle-btn" aria-label="Toggle password visibility" title="Show password">
              <?= $eye_svg ?>
            </button>
          </div>
        </div>

        <button type="submit" class="search-btn" style="margin-top:14px;">Update Password</button>
      </form>
    <?php else: ?>
      <div style="text-align:center; margin-top:20px;">
        <a href="forgot-password.php" class="btn" style="width:100%; text-align:center; box-sizing:border-box;">Request a new reset link</a>
      </div>
    <?php endif; ?>

    <div class="auth-footer" style="margin-top:24px; text-align:center;">
      <p style="font-size:14px; margin:0;">
        <a href="signin.php">Back to Sign in</a>
      </p>
    </div>
  </div>
</section>

<?php include __DIR__ . '/includes/footer_simple.php'; ?>

<script src="auth.js"></script>
</body>
</html>
