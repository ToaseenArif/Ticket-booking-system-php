<?php
namespace Symfony\Component\Mime;
use Symfony\Component\Mime\Header\Headers;
use Symfony\Component\Mime\Part\AbstractPart;

class Message extends RawMessage {
    private Headers $headers;
    private ?AbstractPart $body;

    public function __construct(?Headers $headers = null, ?AbstractPart $body = null) {
        parent::__construct();
        $this->headers = $headers ?? new Headers();
        $this->body = $body;
    }

    public function getHeaders(): Headers { return $this->headers; }
    public function getBody(): ?AbstractPart { return $this->body; }
    public function setBody(?AbstractPart $body): self {
        $this->body = $body;
        return $this;
    }

    public function toString(): string {
        $h = $this->headers->toString();
        $b = $this->body ? $this->body->bodyToString() : "";
        if ($this->body) {
            $partH = $this->body->getHeaders()->toString();
            if ($partH !== "" && !str_contains($h, "Content-Type:")) {
                $h .= "\r\n" . $partH;
            }
        }
        return $h . "\r\n\r\n" . $b;
    }
}
