<?php
/**
 * mail_config.php
 * Central SMTP & Environment Configuration for Wayfare.
 *
 * NOTE: For Gmail SMTP, Google requires a 16-character App Password.
 * Generate one at: https://myaccount.google.com/apppasswords
 * (Requires 2-Step Verification to be turned on in your Google Account).
 */

// Function to load and parse .env file if present
if (!function_exists('load_wayfare_env')) {
    function load_wayfare_env(?string $envFile = null): void {
        $path = $envFile ?: __DIR__ . '/.env';
        if (!file_exists($path) || !is_readable($path)) {
            return;
        }

        $lines = file($path, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);
        foreach ($lines as $line) {
            $line = trim($line);
            if ($line === '' || str_starts_with($line, '#') || str_starts_with($line, ';')) {
                continue;
            }
            if (str_contains($line, '=')) {
                [$key, $val] = explode('=', $line, 2);
                $key = trim($key);
                $val = trim($val);

                // Strip surrounding single or double quotes
                if ((str_starts_with($val, '"') && str_ends_with($val, '"')) ||
                    (str_starts_with($val, "'") && str_ends_with($val, "'"))) {
                    $val = substr($val, 1, -1);
                }

                if (!getenv($key)) {
                    putenv("{$key}={$val}");
                }
                $_ENV[$key] = $val;
                $_SERVER[$key] = $val;
            }
        }
    }
}

// Bootstrap .env loading
load_wayfare_env();

// Helper to safely inspect configuration without exposing sensitive passwords
if (!function_exists('get_mail_env_status')) {
    function get_mail_env_status(): array {
        return [
            'APP_ENV'        => defined('APP_ENV') ? APP_ENV : 'development',
            'APP_URL'        => defined('APP_URL') ? APP_URL : 'http://127.0.0.1:8000',
            'MAIL_HOST'      => defined('MAIL_HOST') && MAIL_HOST !== '' ? MAIL_HOST : 'NOT SET',
            'MAIL_PORT'      => defined('MAIL_PORT') ? (string)MAIL_PORT : '587',
            'MAIL_USERNAME'  => defined('MAIL_USERNAME') && MAIL_USERNAME !== '' ? (str_contains(MAIL_USERNAME, '@') ? substr(MAIL_USERNAME, 0, 3) . '***@' . explode('@', MAIL_USERNAME)[1] : 'SET') : 'NOT SET',
            'MAIL_PASSWORD'  => defined('MAIL_PASSWORD') && MAIL_PASSWORD !== '' && MAIL_PASSWORD !== 'your-16-char-gmail-app-password' ? 'SET (16-char App Password)' : 'NOT SET / DEFAULT PLACEHOLDER',
            'MAIL_FROM'      => defined('MAIL_FROM') && MAIL_FROM !== '' ? MAIL_FROM : 'NOT SET',
            'MAIL_FROM_NAME' => defined('MAIL_FROM_NAME') && MAIL_FROM_NAME !== '' ? MAIL_FROM_NAME : 'Wayfare',
            'OPENSSL'        => extension_loaded('openssl') ? 'ENABLED (Ready for TLS)' : 'DISABLED',
            'FILEINFO'       => extension_loaded('fileinfo') ? 'ENABLED' : 'DISABLED',
            'GD'             => extension_loaded('gd') ? 'ENABLED' : 'DISABLED',
        ];
    }
}

// Application Environment & Base URL
if (!defined('APP_ENV')) define('APP_ENV', getenv('APP_ENV') ?: 'development');
if (!defined('APP_URL')) define('APP_URL', getenv('APP_URL') ?: 'http://127.0.0.1:8000');

// SMTP Server Configuration (Gmail SMTP with STARTTLS on Port 587)
if (!defined('MAIL_HOST')) define('MAIL_HOST', getenv('MAIL_HOST') ?: (getenv('WAYFARE_SMTP_HOST') ?: 'smtp.gmail.com'));
if (!defined('MAIL_PORT')) define('MAIL_PORT', (int)(getenv('MAIL_PORT') ?: (getenv('WAYFARE_SMTP_PORT') ?: 587))); // 587 (STARTTLS) or 465 (SSL)
if (!defined('MAIL_USERNAME')) define('MAIL_USERNAME', getenv('MAIL_USERNAME') ?: (getenv('WAYFARE_SMTP_USER') ?: ''));
if (!defined('MAIL_PASSWORD')) define('MAIL_PASSWORD', getenv('MAIL_PASSWORD') ?: (getenv('WAYFARE_SMTP_PASS') ?: ''));

// Sender & Administrative Info
if (!defined('MAIL_FROM')) define('MAIL_FROM', getenv('MAIL_FROM') ?: (getenv('WAYFARE_MAIL_FROM') ?: 'noreply@wayfare.pk'));
if (!defined('MAIL_FROM_NAME')) define('MAIL_FROM_NAME', getenv('MAIL_FROM_NAME') ?: 'Wayfare');
if (!defined('ADMIN_EMAIL')) define('ADMIN_EMAIL', getenv('ADMIN_EMAIL') ?: (getenv('WAYFARE_ADMIN_EMAIL') ?: 'admin@wayfare.pk'));

// Mail Error Log
if (!defined('MAIL_LOG_FILE')) define('MAIL_LOG_FILE', __DIR__ . '/mail_error.log');
