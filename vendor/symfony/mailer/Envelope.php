<?php
namespace Symfony\Component\Mailer;
use Symfony\Component\Mime\Address;
use Symfony\Component\Mime\RawMessage;
use Symfony\Component\Mime\Email;
use Symfony\Component\Mailer\Exception\InvalidArgumentException;

class Envelope {
    private Address $sender;
    /** @var Address[] */
    private array $recipients = [];

    public function __construct(Address $sender, array $recipients) {
        $this->sender = $sender;
        $this->setRecipients($recipients);
    }

    public static function create(RawMessage $message): self {
        if ($message instanceof Email) {
            $from = $message->getFrom()[0] ?? null;
            if (!$from) {
                throw new InvalidArgumentException("An email must have a \"From\" address.");
            }
            $recipients = array_merge($message->getTo(), $message->getCc(), $message->getBcc());
            if (empty($recipients)) {
                throw new InvalidArgumentException("An email must have at least one recipient (To, Cc, Bcc).");
            }
            return new self($from, $recipients);
        }
        throw new InvalidArgumentException("Unsupported message type.");
    }

    public function getSender(): Address { return $this->sender; }
    public function setSender(Address $sender): void { $this->sender = $sender; }

    /** @return Address[] */
    public function getRecipients(): array { return $this->recipients; }

    public function setRecipients(array $recipients): void {
        if (empty($recipients)) {
            throw new InvalidArgumentException("An envelope must have at least one recipient.");
        }
        $this->recipients = Address::createArray($recipients);
    }
}
