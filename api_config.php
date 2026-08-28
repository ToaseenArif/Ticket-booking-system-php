<?php
/**
 * api_config.php
 * Central Server-Side API Keys & Gateway Configuration Loader for Wayfare.
 *
 * NOTE: Keeps sensitive API secrets isolated on the server.
 * Secrets are NEVER printed to HTML, JS, or client-side responses.
 */

// Load optional .env file if present in workspace root
$envFile = __DIR__ . '/.env';
if (file_exists($envFile)) {
    $lines = file($envFile, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);
    foreach ($lines as $line) {
        $line = trim($line);
        if ($line === '' || str_starts_with($line, '#')) continue;
        if (str_contains($line, '=')) {
            list($key, $val) = explode('=', $line, 2);
            $key = trim($key);
            $val = trim($val);
            if (!getenv($key)) {
                putenv("$key=$val");
                $_ENV[$key] = $val;
            }
        }
    }
}

// Payment Gateway Settings
define('PAYMENT_GATEWAY_MODE', getenv('PAYMENT_GATEWAY_MODE') ?: 'demo'); // 'demo', 'sandbox', 'live'
define('PAYMENT_API_KEY', getenv('PAYMENT_API_KEY') ?: 'pk_test_placeholder_wayfare_card_gateway');
define('PAYMENT_SECRET_KEY', getenv('PAYMENT_SECRET_KEY') ?: 'sk_test_placeholder_wayfare_secret_key');
define('EASYPAISA_STORE_ID', getenv('EASYPAISA_STORE_ID') ?: 'ep_store_placeholder_10293');
define('EASYPAISA_HASH_KEY', getenv('EASYPAISA_HASH_KEY') ?: 'ep_hash_placeholder_key_8831');

// Maps & Geolocation API
define('MAPS_API_KEY', getenv('MAPS_API_KEY') ?: 'AIzaSyPlaceholder_GoogleMaps_Wayfare');

/**
 * Returns true if payment processor is currently in DEMO mode
 */
function is_demo_payment_mode(): bool {
    return (PAYMENT_GATEWAY_MODE === 'demo' || str_contains(PAYMENT_API_KEY, 'placeholder'));
}

/**
 * Securely generate a unique transaction reference
 */
function generate_transaction_reference(string $prefix = 'WF-TXN'): string {
    return $prefix . '-' . strtoupper(substr(bin2hex(random_bytes(6)), 0, 10));
}
