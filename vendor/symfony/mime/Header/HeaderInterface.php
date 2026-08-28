<?php
namespace Symfony\Component\Mime\Header;
interface HeaderInterface {
    public function getName(): string;
    public function getBodyAsString(): string;
    public function toString(): string;
}
