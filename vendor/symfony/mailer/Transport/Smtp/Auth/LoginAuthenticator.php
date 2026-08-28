<?php
namespace Symfony\Component\Mailer\Transport\Smtp\Auth;
use Symfony\Component\Mailer\Transport\Smtp\EsmtpTransport;

class LoginAuthenticator implements AuthenticatorInterface {
    public function getAuthKeyword(): string { return "LOGIN"; }
    public function authenticate(EsmtpTransport $client): void {
        $client->executeCommand("AUTH LOGIN\r\n", [334]);
        $client->executeCommand(base64_encode($client->getUsername()) . "\r\n", [334]);
        $client->executeCommand(base64_encode($client->getPassword()) . "\r\n", [235]);
    }
}
