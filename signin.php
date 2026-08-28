<?php
require_once __DIR__ . '/config.php';
require_once __DIR__ . '/includes/mailer.php';

$active_form    = 'signin-form';
$signin_error   = '';
$signup_error   = '';
$signup_success = '';
$signin_values  = ['email' => ''];
$signup_values  = ['name' => '', 'email' => ''];

if (is_logged_in()) {
    header('Location: index.php');
    exit;
}

// Check for successful password reset redirect
if (isset($_GET['reset']) && $_GET['reset'] === 'success') {
    $signup_success = '✅ Your password has been reset successfully! Please sign in with your new password.';
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    // ---------------- SIGN IN ----------------
    if (($_POST['form'] ?? '') === 'signin') {
        $active_form = 'signin-form';
        $email    = trim($_POST['signin_email'] ?? '');
        $password = trim($_POST['signin_password'] ?? '');
        $signin_values['email'] = $email;

        if ($email === '' || $password === '') {
            $signin_error = 'Please fill in both your email and password.';
        } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
            $signin_error = 'Please enter a valid email address.';
        } else {
            $stmt = $pdo->prepare('SELECT id, name, password_hash FROM users WHERE email = :email');
            $stmt->execute(['email' => $email]);
            $user = $stmt->fetch();

            if ($user && password_verify($password, $user['password_hash'])) {
                $_SESSION['user_id']   = $user['id'];
                $_SESSION['user_name'] = $user['name'];

                $redirect = $_SESSION['redirect_after_login'] ?? 'index.php';
                unset($_SESSION['redirect_after_login']);
                header('Location: ' . $redirect);
                exit;
            }
            $signin_error = 'Incorrect email or password.';
        }
    }

    // ---------------- SIGN UP ----------------
    if (($_POST['form'] ?? '') === 'signup') {
        $active_form = 'signup-form';
        $name     = trim($_POST['signup_name'] ?? '');
        $email    = trim($_POST['signup_email'] ?? '');
        $password = trim($_POST['signup_password'] ?? '');
        $confirm  = trim($_POST['signup_confirm'] ?? '');
        $signup_values = ['name' => $name, 'email' => $email];

        if ($name === '' || $email === '' || $password === '' || $confirm === '') {
            $signup_error = 'Please fill in every field to create your account.';
        } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
            $signup_error = 'Please enter a valid email address.';
        } elseif (strlen($password) < 6) {
            $signup_error = 'Password must be at least 6 characters long.';
        } elseif ($password !== $confirm) {
            $signup_error = 'Passwords do not match. Please try again.';
        } else {
            $check = $pdo->prepare('SELECT id FROM users WHERE email = :email');
            $check->execute(['email' => $email]);
            if ($check->fetch()) {
                $signup_error = 'An account with that email already exists.';
            } else {
                $stmt = $pdo->prepare(
                    'INSERT INTO users (name, email, password_hash) VALUES (:name, :email, :hash)'
                );
                $stmt->execute([
                    'name'  => $name,
                    'email' => $email,
                    'hash'  => password_hash($password, PASSWORD_DEFAULT),
                ]);

                // Dispatch registration welcome email via Symfony Mailer
                sendRegistrationWelcomeEmail($email, $name);

                $active_form = 'signin-form';
                $signin_values['email'] = $email;
                $signup_success = '🎉 Account created successfully! A welcome email has been sent. You can now sign in.';
            }
        }
    }
}

$eye_svg = '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M1 12s4-8 11-8 11 8 11 8-4 8-11 8-11-8-11-8z"></path><circle cx="12" cy="12" r="3"></circle></svg>';

$full_nav = false;
$page_title = 'Sign in — Wayfare';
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

    <div class="tabs" id="auth-tabs">
      <div class="tab <?= $active_form === 'signin-form' ? 'active' : '' ?>" data-form="signin-form">Sign in</div>
      <div class="tab <?= $active_form === 'signup-form' ? 'active' : '' ?>" data-form="signup-form">Sign up</div>
    </div>

    <!-- SIGN IN FORM -->
    <form id="signin-form" class="auth-form <?= $active_form !== 'signin-form' ? 'hidden' : '' ?>" method="post" action="signin.php">
      <input type="hidden" name="form" value="signin">
      <p class="auth-title">Welcome back</p>
      <p class="auth-sub">Sign in to manage your bookings and get instant e-tickets.</p>

      <?php if (!empty($signup_success)): ?>
        <div class="alert-box alert-success"><?= h($signup_success) ?></div>
      <?php endif; ?>
      <?php if ($signin_error): ?>
        <div class="alert-box alert-error"><?= h($signin_error) ?></div>
      <?php endif; ?>

      <div class="field">
        <label for="signin-email">Email address</label>
        <input type="email" name="signin_email" id="signin-email" placeholder="you@example.com" value="<?= h($signin_values['email']) ?>" required>
      </div>
      <div class="field">
        <label for="signin-password">Password</label>
        <div class="password-input-wrap">
          <input type="password" name="signin_password" id="signin-password" placeholder="Enter your password" required>
          <button type="button" class="password-toggle-btn" aria-label="Toggle password visibility" title="Show password">
            <?= $eye_svg ?>
          </button>
        </div>
      </div>

      <div class="auth-row">
        <label class="remember"><input type="checkbox"> Remember me</label>
        <a href="forgot-password.php" class="link-btn" style="color:var(--primary); font-weight:600;">Forgot password?</a>
      </div>

      <button type="submit" class="search-btn">Sign in</button>
    </form>

    <!-- SIGN UP FORM -->
    <form id="signup-form" class="auth-form <?= $active_form !== 'signup-form' ? 'hidden' : '' ?>" method="post" action="signin.php">
      <input type="hidden" name="form" value="signup">
      <p class="auth-title">Create your account</p>
      <p class="auth-sub">Join Wayfare to book faster next time.</p>

      <?php if ($signup_error): ?>
        <div class="alert-box alert-error"><?= h($signup_error) ?></div>
      <?php endif; ?>

      <div class="field">
        <label for="signup-name">Full name</label>
        <input type="text" name="signup_name" id="signup-name" placeholder="Your name" value="<?= h($signup_values['name']) ?>" required>
      </div>
      <div class="field">
        <label for="signup-email">Email address</label>
        <input type="email" name="signup_email" id="signup-email" placeholder="you@example.com" value="<?= h($signup_values['email']) ?>" required>
      </div>
      <div class="field">
        <label for="signup-password">Password</label>
        <div class="password-input-wrap">
          <input type="password" name="signup_password" id="signup-password" placeholder="At least 6 characters" required>
          <button type="button" class="password-toggle-btn" aria-label="Toggle password visibility" title="Show password">
            <?= $eye_svg ?>
          </button>
        </div>
      </div>
      <div class="field">
        <label for="signup-confirm">Confirm password</label>
        <div class="password-input-wrap">
          <input type="password" name="signup_confirm" id="signup-confirm" placeholder="Re-enter your password" required>
          <button type="button" class="password-toggle-btn" aria-label="Toggle password visibility" title="Show password">
            <?= $eye_svg ?>
          </button>
        </div>
      </div>

      <button type="submit" class="search-btn">Create account</button>
    </form>

  </div>
</section>

<?php include __DIR__ . '/includes/footer_simple.php'; ?>

<script src="auth.js"></script>
</body>
</html>
