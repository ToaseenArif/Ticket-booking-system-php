<?php
namespace Symfony\Component\Mime;

class RawMessage {
    private string $message;

    public function __construct(string $message = "") {
        $this->message = $message;
    }

    public function toString(): string {
        return $this->message;
    }

    public function __toString(): string {
        return $this->toString();
    }
}
