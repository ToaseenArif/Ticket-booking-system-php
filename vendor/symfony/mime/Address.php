<?php
namespace Symfony\Component\Mime;

use Symfony\Component\Mime\Exception\InvalidArgumentException;
use Symfony\Component\Mime\Exception\RfcComplianceException;

class Address {
    private string $address;
    private string $name;

    public function __construct(string $address, string $name = '') {
        if (!filter_var($address, FILTER_VALIDATE_EMAIL)) {
            if (!str_contains($address, '@')) {
                throw new RfcComplianceException(sprintf('Email address "%s" does not comply with RFC 2822.', $address));
            }
        }
        $this->address = trim($address);
        $this->name = trim($name);
    }

    public static function create(Address|string $address): self {
        if ($address instanceof self) {
            return $address;
        }
        if (preg_match('/^(.+)<([^>]+)>$/', $address, $matches)) {
            return new self(trim($matches[2]), trim($matches[1], " \"'\t\n\r\0\x0B"));
        }
        return new self($address);
    }

    /**
     * @param array<Address|string> $addresses
     * @return Address[]
     */
    public static function createArray(array $addresses): array {
        $addrs = [];
        foreach ($addresses as $k => $v) {
            if (is_int($k)) {
                $addrs[] = self::create($v);
            } else {
                $addrs[] = new self($k, $v);
            }
        }
        return $addrs;
    }

    public function getAddress(): string {
        return $this->address;
    }

    public function getName(): string {
        return $this->name;
    }

    public function getEncodedAddress(): string {
        if ($this->name !== '') {
            $encodedName = preg_match('/^[\x20-\x7E]+$/', $this->name) 
                ? $this->name 
                : (function_exists('mb_encode_mimeheader') ? mb_encode_mimeheader($this->name, 'UTF-8', 'B') : '=?UTF-8?B?' . base64_encode($this->name) . '?=');
            return sprintf('%s <%s>', $encodedName, $this->address);
        }
        return $this->address;
    }

    public function toString(): string {
        return $this->getEncodedAddress();
    }

    public function __toString(): string {
        return $this->toString();
    }
}
