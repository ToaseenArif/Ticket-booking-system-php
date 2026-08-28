<?php
namespace Symfony\Component\Mailer\Transport;
use Symfony\Component\Mime\RawMessage;
use Symfony\Component\Mailer\Envelope;
use Symfony\Component\Mailer\SentMessage;

interface TransportInterface {
    public function send(RawMessage $message, ?Envelope $envelope = null): ?SentMessage;
    public function __toString(): string;
}
