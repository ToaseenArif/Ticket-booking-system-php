<?php
/**
 * admin/includes/auth.php
 * Admin Authentication Middleware and Utilities
 */

require_once __DIR__ . '/../../config.php';

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

/**
 * Check if the currently logged-in session has admin privileges
 */
function is_admin_logged_in(): bool {
    return isset($_SESSION['admin_id']) && 
           isset($_SESSION['admin_role']) && 
           $_SESSION['admin_role'] === 'admin';
}

/**
 * Enforce admin authentication on protected admin pages
 */
function require_admin(): void {
    if (!is_admin_logged_in()) {
        $_SESSION['admin_redirect'] = $_SERVER['REQUEST_URI'] ?? 'index.php';
        header('Location: login.php');
        exit;
    }
}

/**
 * Generate CSRF token for admin forms
 */
function admin_csrf_token(): string {
    if (empty($_SESSION['admin_csrf_token'])) {
        $_SESSION['admin_csrf_token'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['admin_csrf_token'];
}

/**
 * Verify CSRF token
 */
function verify_admin_csrf(?string $token): bool {
    if (!$token || empty($_SESSION['admin_csrf_token'])) {
        return false;
    }
    return hash_equals($_SESSION['admin_csrf_token'], $token);
}

/**
 * Helper to get current admin details
 */
function get_current_admin(): array {
    return [
        'id'    => $_SESSION['admin_id'] ?? 0,
        'name'  => $_SESSION['admin_name'] ?? 'Administrator',
        'email' => $_SESSION['admin_email'] ?? '',
        'role'  => $_SESSION['admin_role'] ?? 'admin',
    ];
}
