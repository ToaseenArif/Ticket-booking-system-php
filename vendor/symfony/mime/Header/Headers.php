<?php
namespace Symfony\Component\Mime\Header;
use Symfony\Component\Mime\Address;

class Headers {
    /** @var array<string, HeaderInterface[]> */
    private array $headers = [];

    public function add(HeaderInterface $header): self {
        $key = strtolower($header->getName());
        $this->headers[$key][] = $header;
        return $this;
    }

    public function addTextHeader(string $name, string $value): self {
        return $this->add(new UnstructuredHeader($name, $value));
    }

    public function addMailboxListHeader(string $name, array $addresses): self {
        return $this->add(new MailboxListHeader($name, $addresses));
    }

    public function set(HeaderInterface $header): self {
        $key = strtolower($header->getName());
        $this->headers[$key] = [$header];
        return $this;
    }

    public function get(string $name): ?HeaderInterface {
        $key = strtolower($name);
        return $this->headers[$key][0] ?? null;
    }

    public function has(string $name): bool {
        return isset($this->headers[strtolower($name)]);
    }

    public function remove(string $name): void {
        unset($this->headers[strtolower($name)]);
    }

    /** @return HeaderInterface[] */
    public function all(): array {
        $res = [];
        foreach ($this->headers as $list) {
            foreach ($list as $h) {
                $res[] = $h;
            }
        }
        return $res;
    }

    public function toString(): string {
        $lines = [];
        foreach ($this->all() as $header) {
            $lines[] = $header->toString();
        }
        return implode("\r\n", $lines);
    }
}
