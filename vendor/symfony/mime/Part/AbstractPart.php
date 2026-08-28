<?php
namespace Symfony\Component\Mime\Part;
use Symfony\Component\Mime\Header\Headers;

abstract class AbstractPart {
    protected Headers $headers;

    public function __construct() {
        $this->headers = new Headers();
    }

    public function getHeaders(): Headers { return $this->headers; }
    abstract public function bodyToString(): string;
    abstract public function getMediaType(): string;
    abstract public function getMediaSubtype(): string;

    public function toString(): string {
        return $this->bodyToString();
    }
}
