<?php
namespace Symfony\Component\Mailer\Transport;
use Symfony\Component\Mime\RawMessage;
use Symfony\Component\Mailer\Envelope;
use Symfony\Component\Mailer\SentMessage;

abstract class AbstractTransport implements TransportInterface {
    public function send(RawMessage $message, ?Envelope $envelope = null): ?SentMessage {
        if ($envelope === null) {
            $envelope = Envelope::create($message);
        }
        $sentMessage = new SentMessage($message, $envelope);
        $this->doSend($sentMessage);
        return $sentMessage;
    }

    abstract protected function doSend(SentMessage $message): void;
}
