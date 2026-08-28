<?php
namespace Symfony\Component\Mailer;
use Symfony\Component\Mailer\Transport\TransportInterface;
use Symfony\Component\Mime\RawMessage;

class Mailer implements MailerInterface {
    private TransportInterface $transport;

    public function __construct(TransportInterface $transport) {
        $this->transport = $transport;
    }

    public function send(RawMessage $message, ?Envelope $envelope = null): void {
        $this->transport->send($message, $envelope);
    }
}
