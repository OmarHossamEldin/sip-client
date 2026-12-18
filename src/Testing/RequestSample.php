<?php

namespace Reneknox\Sip\Testing;

final class RequestSample
{
    public function __construct(
        public readonly string $method,
        public readonly int $status,
        public readonly float $startedAt,
        public readonly float $seconds,
        public readonly ?float $firstResponseAfter,
        public readonly bool $generatedLocally,
    ) {}

    public function succeeded(): bool
    {
        return $this->status >= 200 && $this->status < 300;
    }
}
