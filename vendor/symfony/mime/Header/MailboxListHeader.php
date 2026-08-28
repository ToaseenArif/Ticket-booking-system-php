<?php
namespace Symfony\Component\Mime\Header;
use Symfony\Component\Mime\Address;

class MailboxListHeader implements HeaderInterface {
    private string $name;
    /** @var Address[] */
    private array $addresses = [];

    public function __construct(string $name, array $addresses = []) {
        $this->name = $name;
        $this->setAddresses($addresses);
    }

    public function getName(): string { return $this->name; }

    public function setAddresses(array $addresses): void {
        $this->addresses = Address::createArray($addresses);
    }

    public function addAddresses(array $addresses): void {
        foreach (Address::createArray($addresses) as $addr) {
            $this->addresses[] = $addr;
        }
    }

    /** @return Address[] */
    public function getAddresses(): array { return $this->addresses; }

    public function getBodyAsString(): string {
        $strs = [];
        foreach ($this->addresses as $addr) {
            $strs[] = $addr->getEncodedAddress();
        }
        return implode(", ", $strs);
    }

    public function toString(): string {
        return $this->name . ": " . $this->getBodyAsString();
    }
}
