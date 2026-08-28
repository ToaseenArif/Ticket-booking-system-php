<?php
namespace Symfony\Component\Mailer\Transport\Smtp\Auth;
use Symfony\Component\Mailer\Transport\Smtp\EsmtpTransport;

class PlainAuthenticator implements AuthenticatorInterface {
    public function getAuthKeyword(): string { return "PLAIN"; }
    public function authenticate(EsmtpTransport $client): void {
        $u = $client->getUsername();
        $p = $client->getPassword();
        $cred = base64_encode("\0" . $u . "\0" . $p);
        $client->executeCommand("AUTH PLAIN " . $cred . "\r\n", [235]);
    }
}
