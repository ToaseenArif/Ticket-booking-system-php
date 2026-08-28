<?php
namespace Symfony\Component\Mime\Header;

class UnstructuredHeader implements HeaderInterface {
    private string $name;
    private string $value;

    public function __construct(string $name, string $value) {
        $this->name = $name;
        $this->value = $value;
    }

    public function getName(): string { return $this->name; }
    public function getValue(): string { return $this->value; }
    public function setValue(string $value): void { $this->value = $value; }

    public function getBodyAsString(): string {
        if (preg_match('/^[\x20-\x7E]+$/', $this->value)) {
            return $this->value;
        }
        if (function_exists('mb_encode_mimeheader')) {
            return mb_encode_mimeheader($this->value, 'UTF-8', 'B');
        }
        return '=?UTF-8?B?' . base64_encode($this->value) . '?=';
    }

    public function toString(): string {
        return $this->name . ': ' . $this->getBodyAsString();
    }
}
