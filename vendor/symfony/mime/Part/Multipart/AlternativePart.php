<?php
namespace Symfony\Component\Mime\Part\Multipart;
use Symfony\Component\Mime\Part\AbstractPart;

class AlternativePart extends AbstractPart {
    /** @var AbstractPart[] */
    private array $parts;
    private string $boundary;

    public function __construct(AbstractPart ...$parts) {
        parent::__construct();
        $this->parts = $parts;
        $this->boundary = "=_" . md5(uniqid("", true));
        $this->headers->addTextHeader("Content-Type", "multipart/alternative; boundary=\"" . $this->boundary . "\"");
    }

    public function getMediaType(): string { return "multipart"; }
    public function getMediaSubtype(): string { return "alternative"; }

    public function bodyToString(): string {
        $body = "";
        foreach ($this->parts as $part) {
            $body .= "--" . $this->boundary . "\r\n";
            $body .= $part->getHeaders()->toString() . "\r\n\r\n";
            $body .= $part->bodyToString() . "\r\n";
        }
        $body .= "--" . $this->boundary . "--\r\n";
        return $body;
    }
}
