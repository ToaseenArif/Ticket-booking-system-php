<?php
namespace Symfony\Component\Mime\Part;

class TextPart extends AbstractPart {
    private string $body;
    private string $charset;
    private string $subtype;

    public function __construct(string $body, ?string $charset = "utf-8", string $subtype = "plain") {
        parent::__construct();
        $this->body = $body;
        $this->charset = strtolower($charset ?? "utf-8");
        $this->subtype = strtolower($subtype);
        $this->headers->addTextHeader("Content-Type", sprintf("text/%s; charset=%s", $this->subtype, $this->charset));
        $this->headers->addTextHeader("Content-Transfer-Encoding", "quoted-printable");
    }

    public function getMediaType(): string { return "text"; }
    public function getMediaSubtype(): string { return $this->subtype; }
    public function bodyToString(): string {
        return quoted_printable_encode($this->body);
    }
}
