<?php

namespace Reneknox\Sip\Message;

use InvalidArgumentException;

final class CSeq
{
    public function __construct(
        public readonly int $number,
        public readonly string $method,
    ) {}

    public static function parse(string $value): self
    {
        if (! preg_match('/^\s*(\d+)\s+(\S+)\s*$/', $value, $matches)) {
            throw new InvalidArgumentException("Invalid CSeq: {$value}");
        }

        return new self((int) $matches[1], $matches[2]);
    }

    public function __toString(): string
    {
        return "{$this->number} {$this->method}";
    }
}
