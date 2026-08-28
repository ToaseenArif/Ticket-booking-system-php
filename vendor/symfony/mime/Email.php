<?php
namespace Symfony\Component\Mime;
use Symfony\Component\Mime\Header\Headers;
use Symfony\Component\Mime\Header\MailboxListHeader;
use Symfony\Component\Mime\Header\UnstructuredHeader;
use Symfony\Component\Mime\Part\AbstractPart;
use Symfony\Component\Mime\Part\TextPart;
use Symfony\Component\Mime\Part\Multipart\AlternativePart;

class Email extends Message {
    private ?string $textBody = null;
    private ?string $htmlBody = null;
    private ?string $textCharset = "utf-8";
    private ?string $htmlCharset = "utf-8";

    public function __construct(?Headers $headers = null, ?AbstractPart $body = null) {
        parent::__construct($headers, $body);
        if (!$this->getHeaders()->has("MIME-Version")) {
            $this->getHeaders()->addTextHeader("MIME-Version", "1.0");
        }
        if (!$this->getHeaders()->has("Date")) {
            $this->getHeaders()->addTextHeader("Date", date("r"));
        }
    }

    public function from(Address|string ...$addresses): self {
        $this->getHeaders()->set(new MailboxListHeader("From", $addresses));
        return $this;
    }

    public function to(Address|string ...$addresses): self {
        $this->getHeaders()->set(new MailboxListHeader("To", $addresses));
        return $this;
    }

    public function addTo(Address|string ...$addresses): self {
        $h = $this->getHeaders()->get("To");
        if ($h instanceof MailboxListHeader) {
            $h->addAddresses($addresses);
        } else {
            $this->to(...$addresses);
        }
        return $this;
    }

    public function cc(Address|string ...$addresses): self {
        $this->getHeaders()->set(new MailboxListHeader("Cc", $addresses));
        return $this;
    }

    public function bcc(Address|string ...$addresses): self {
        $this->getHeaders()->set(new MailboxListHeader("Bcc", $addresses));
        return $this;
    }

    public function replyTo(Address|string ...$addresses): self {
        $this->getHeaders()->set(new MailboxListHeader("Reply-To", $addresses));
        return $this;
    }

    public function subject(string $subject): self {
        $this->getHeaders()->set(new UnstructuredHeader("Subject", $subject));
        return $this;
    }

    public function getSubject(): ?string {
        $h = $this->getHeaders()->get("Subject");
        return $h instanceof UnstructuredHeader ? $h->getValue() : null;
    }

    /** @return Address[] */
    public function getFrom(): array {
        $h = $this->getHeaders()->get("From");
        return $h instanceof MailboxListHeader ? $h->getAddresses() : [];
    }

    /** @return Address[] */
    public function getTo(): array {
        $h = $this->getHeaders()->get("To");
        return $h instanceof MailboxListHeader ? $h->getAddresses() : [];
    }

    /** @return Address[] */
    public function getCc(): array {
        $h = $this->getHeaders()->get("Cc");
        return $h instanceof MailboxListHeader ? $h->getAddresses() : [];
    }

    /** @return Address[] */
    public function getBcc(): array {
        $h = $this->getHeaders()->get("Bcc");
        return $h instanceof MailboxListHeader ? $h->getAddresses() : [];
    }

    /** @return Address[] */
    public function getReplyTo(): array {
        $h = $this->getHeaders()->get("Reply-To");
        return $h instanceof MailboxListHeader ? $h->getAddresses() : [];
    }

    public function text(string $body, string $charset = "utf-8"): self {
        $this->textBody = $body;
        $this->textCharset = $charset;
        $this->updateBody();
        return $this;
    }

    public function getTextBody(): ?string { return $this->textBody; }

    public function html(string $body, string $charset = "utf-8"): self {
        $this->htmlBody = $body;
        $this->htmlCharset = $charset;
        $this->updateBody();
        return $this;
    }

    public function getHtmlBody(): ?string { return $this->htmlBody; }

    private function updateBody(): void {
        if ($this->textBody !== null && $this->htmlBody !== null) {
            $t = new TextPart($this->textBody, $this->textCharset, "plain");
            $h = new TextPart($this->htmlBody, $this->htmlCharset, "html");
            $this->setBody(new AlternativePart($t, $h));
        } elseif ($this->htmlBody !== null) {
            $this->setBody(new TextPart($this->htmlBody, $this->htmlCharset, "html"));
        } elseif ($this->textBody !== null) {
            $this->setBody(new TextPart($this->textBody, $this->textCharset, "plain"));
        }
    }
}
