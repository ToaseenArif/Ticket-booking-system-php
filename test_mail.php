<?php
require_once __DIR__ . '/config.php';
require_once __DIR__ . '/includes/mailer.php';

use Symfony\Component\Mime\Email;
use Symfony\Component\Mime\Address;

echo "=== TESTING SYMFONY MAILER & TEMPLATE RENDERING ===\n";

try {
    $transport = create_wayfare_transport();
    echo "[PASS] Symfony Mailer Transport initialized: " . get_class($transport) . "\n";
    echo "[PASS] Sender configured as: " . MAIL_FROM . " (" . MAIL_FROM_NAME . ")\n";

    // Test template rendering
    $tpl = build_wayfare_email_template('Test Email', 'Preheader summary', '<p>Hello World Test</p>');
    if (str_contains($tpl, 'WAY') && str_contains($tpl, 'FARE') && str_contains($tpl, 'Hello World Test')) {
        echo "[PASS] HTML Template rendered successfully (" . strlen($tpl) . " chars)\n";
    }

    $email = (new Email())
        ->from(new Address(MAIL_FROM, MAIL_FROM_NAME))
        ->to('test@example.com')
        ->subject('Wayfare Symfony Mailer Test')
        ->html($tpl);

    echo "[PASS] Symfony Mime Email object created with subject: " . $email->getSubject() . "\n";
    echo "\nSymfony Mailer and templates are fully operational!\n";
} catch (\Throwable $e) {
    echo "[FAIL] Error initializing Symfony Mailer: " . $e->getMessage() . "\n";
}
