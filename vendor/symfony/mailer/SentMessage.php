<?php
namespace Symfony\Component\Mailer;
use Symfony\Component\Mime\RawMessage;

class SentMessage {
    private RawMessage $message;
    private Envelope $envelope;
    private string $messageId;

    public function __construct(RawMessage $message, Envelope $envelope) {
        $this->message = $message;
        $this->envelope = $envelope;
        $this->messageId = sprintf("<%s@%s>", bin2hex(random_bytes(16)), gethostname() ?: "wayfare.pk");
    }

    public function getMessage(): RawMessage { return $this->message; }
    public function getEnvelope(): Envelope { return $this->envelope; }
    public function getMessageId(): string { return $this->messageId; }
    public function toString(): string { return $this->message->toString(); }
}
