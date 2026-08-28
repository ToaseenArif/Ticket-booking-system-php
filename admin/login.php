<?php
/**
 * admin/login.php
 * Wayfare Admin Authentication Portal
 */

require_once __DIR__ . '/includes/auth.php';

// If already logged in as admin, redirect to dashboard
if (is_admin_logged_in()) {
    header('Location: index.php');
    exit;
}

$login_error = '';
$email_val   = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $email    = trim($_POST['email'] ?? '');
    $password = trim($_POST['password'] ?? '');
    $email_val = $email;

    if ($email === '' || $password === '') {
        $login_error = 'Please enter both your administrator email and password.';
    } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $login_error = 'Please provide a valid email format.';
    } else {
        $stmt = $pdo->prepare('SELECT id, name, email, role, password_hash FROM users WHERE email = :email');
        $stmt->execute(['email' => $email]);
        $user = $stmt->fetch();

        if ($user && password_verify($password, $user['password_hash'])) {
            if ($user['role'] !== 'admin') {
                $login_error = 'Access Denied: Your account does not have administrator privileges.';
            } else {
                // Session fixation protection
                session_regenerate_id(true);
                $_SESSION['admin_id']    = (int) $user['id'];
                $_SESSION['admin_name']  = $user['name'];
                $_SESSION['admin_email'] = $user['email'];
                $_SESSION['admin_role']  = $user['role'];

                $redirect = $_SESSION['admin_redirect'] ?? 'index.php';
                unset($_SESSION['admin_redirect']);
                header('Location: ' . $redirect);
                exit;
            }
        } else {
            $login_error = 'Invalid email or password.';
        }
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Admin Login — Wayfare Management Portal</title>
<link rel="preconnect" href="https://fonts.googleapis.com">
<link href="https://fonts.googleapis.com/css2?family=Big+Shoulders+Display:wght@700;800;900&family=IBM+Plex+Sans:wght@400;500;600;700&display=swap" rel="stylesheet">
<link rel="stylesheet" href="../style.css">
<style>
:root {
  --admin-bg: #0b1120;
  --admin-card: #151f32;
  --admin-border: #1e293b;
  --admin-accent: #38bdf8;
  --admin-primary: #0284c7;
}
body.admin-auth-body {
  background-color: var(--admin-bg);
  background-image: 
    radial-gradient(circle at 15% 50%, rgba(2, 132, 199, 0.12) 0%, transparent 40%),
    radial-gradient(circle at 85% 30%, rgba(99, 102, 241, 0.1) 0%, transparent 40%);
  min-height: 100vh;
  display: flex;
  flex-direction: column;
  justify-content: center;
  align-items: center;
  padding: 24px;
  font-family: 'IBM Plex Sans', sans-serif;
  color: #f1f5f9;
}
.admin-login-box {
  width: 100%;
  max-width: 440px;
  background: var(--admin-card);
  border: 1px solid var(--admin-border);
  border-radius: 20px;
  padding: 40px 36px;
  box-shadow: 0 25px 50px -12px rgba(0, 0, 0, 0.5);
  position: relative;
  overflow: hidden;
}
.admin-login-box::before {
  content: '';
  position: absolute;
  top: 0;
  left: 0;
  right: 0;
  height: 4px;
  background: linear-gradient(90deg, #0284c7, #38bdf8, #818cf8);
}
.admin-brand {
  display: flex;
  align-items: center;
  gap: 12px;
  margin-bottom: 24px;
}
.admin-brand-icon {
  width: 40px;
  height: 40px;
  background: linear-gradient(135deg, #0284c7, #38bdf8);
  border-radius: 10px;
  display: flex;
  align-items: center;
  justify-content: center;
  color: #fff;
  font-family: 'Big Shoulders Display', sans-serif;
  font-size: 22px;
  font-weight: 900;
}
.admin-brand-text h1 {
  font-family: 'Big Shoulders Display', sans-serif;
  font-size: 28px;
  font-weight: 900;
  letter-spacing: 0.04em;
  margin: 0;
  color: #ffffff;
  line-height: 1;
}
.admin-badge {
  display: inline-block;
  background: rgba(56, 189, 248, 0.15);
  color: #38bdf8;
  font-size: 11px;
  font-weight: 700;
  text-transform: uppercase;
  letter-spacing: 0.1em;
  padding: 3px 8px;
  border-radius: 4px;
  border: 1px solid rgba(56, 189, 248, 0.3);
  margin-top: 4px;
}
.admin-login-title {
  font-size: 20px;
  font-weight: 700;
  color: #ffffff;
  margin: 0 0 6px 0;
}
.admin-login-subtitle {
  font-size: 13.5px;
  color: #94a3b8;
  margin: 0 0 24px 0;
}
.admin-form .field {
  margin-bottom: 18px;
}
.admin-form label {
  display: block;
  font-size: 12.5px;
  font-weight: 600;
  color: #cbd5e1;
  margin-bottom: 6px;
  text-transform: uppercase;
  letter-spacing: 0.05em;
}
.admin-form input[type="email"],
.admin-form input[type="password"] {
  width: 100%;
  background: #0f172a;
  border: 1px solid #334155;
  color: #f8fafc;
  padding: 12px 14px;
  border-radius: 8px;
  font-size: 14.5px;
  font-family: inherit;
  box-sizing: border-box;
  transition: border-color 0.2s, box-shadow 0.2s;
}
.admin-form input:focus {
  outline: none;
  border-color: #38bdf8;
  box-shadow: 0 0 0 3px rgba(56, 189, 248, 0.2);
}
.admin-btn-submit {
  width: 100%;
  background: linear-gradient(135deg, #0284c7, #0369a1);
  color: #ffffff;
  border: none;
  padding: 13px 20px;
  border-radius: 8px;
  font-size: 15px;
  font-weight: 700;
  cursor: pointer;
  letter-spacing: 0.03em;
  transition: transform 0.15s, background 0.2s, box-shadow 0.2s;
  box-shadow: 0 4px 14px rgba(2, 132, 199, 0.4);
  margin-top: 10px;
}
.admin-btn-submit:hover {
  background: linear-gradient(135deg, #0369a1, #075985);
  box-shadow: 0 6px 18px rgba(2, 132, 199, 0.5);
  transform: translateY(-1px);
}
.admin-btn-submit:active {
  transform: translateY(0);
}
.admin-alert-error {
  background: rgba(239, 68, 68, 0.15);
  border: 1px solid rgba(239, 68, 68, 0.4);
  color: #fca5a5;
  padding: 12px 16px;
  border-radius: 8px;
  font-size: 13.5px;
  margin-bottom: 20px;
  display: flex;
  align-items: center;
  gap: 10px;
}
.admin-back-link {
  margin-top: 24px;
  text-align: center;
  font-size: 13px;
  color: #64748b;
}
.admin-back-link a {
  color: #38bdf8;
  text-decoration: none;
  font-weight: 600;
}
.admin-back-link a:hover {
  text-decoration: underline;
}
</style>
</head>
<body class="admin-auth-body">

<div class="admin-login-box">
  <div class="admin-brand">
    <div class="admin-brand-icon">W</div>
    <div class="admin-brand-text">
      <h1>WAYFARE</h1>
      <span class="admin-badge">Admin Portal</span>
    </div>
  </div>

  <h2 class="admin-login-title">Sign in to Dashboard</h2>
  <p class="admin-login-subtitle">Enter your administrator credentials to continue.</p>

  <?php if ($login_error): ?>
    <div class="admin-alert-error">
      <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="12" r="10"></circle><line x1="12" y1="8" x2="12" y2="12"></line><line x1="12" y1="16" x2="12.01" y2="16"></line></svg>
      <span><?= h($login_error) ?></span>
    </div>
  <?php endif; ?>

  <form method="post" action="login.php" class="admin-form">
    <div class="field">
      <label for="email">Admin Email</label>
      <input type="email" id="email" name="email" value="<?= h($email_val) ?>" placeholder="Enter admin email address" required autofocus>
    </div>

    <div class="field">
      <label for="password">Password</label>
      <input type="password" id="password" name="password" placeholder="Enter administrator password" required>
    </div>

    <button type="submit" class="admin-btn-submit">Authenticate &rarr;</button>
  </form>

  <div class="admin-back-link">
    &larr; Return to <a href="../index.php">Wayfare Customer Website</a>
  </div>
</div>

</body>
</html>
