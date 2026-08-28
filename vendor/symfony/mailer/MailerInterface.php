<?php
namespace Symfony\Component\Mailer;
use Symfony\Component\Mime\RawMessage;

interface MailerInterface {
    public function send(RawMessage $message, ?Envelope $envelope = null): void;
}
