<?php
/**
 * admin/logout.php
 * Admin Logout Script
 */

require_once __DIR__ . '/includes/auth.php';

// Clear admin session variables specifically
unset(
    $_SESSION['admin_id'],
    $_SESSION['admin_name'],
    $_SESSION['admin_email'],
    $_SESSION['admin_role'],
    $_SESSION['admin_csrf_token'],
    $_SESSION['admin_redirect']
);

// Redirect to login page
header('Location: login.php?msg=logged_out');
exit;
