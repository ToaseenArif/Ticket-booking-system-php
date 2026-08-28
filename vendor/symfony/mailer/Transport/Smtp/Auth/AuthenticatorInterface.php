<?php
namespace Symfony\Component\Mailer\Transport\Smtp\Auth;
use Symfony\Component\Mailer\Transport\Smtp\EsmtpTransport;

interface AuthenticatorInterface {
    public function getAuthKeyword(): string;
    public function authenticate(EsmtpTransport $client): void;
}
