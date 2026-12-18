<?php

namespace Reneknox\Sip\Testing;

use Reneknox\Sip\Call\Enums\CallOutcome;

final class CallSample
{
    public function __construct(
        public readonly bool $incoming,
        public readonly CallOutcome $outcome,
        public readonly float $startedAt,
        public readonly float $seconds,
        public readonly ?float $ringingAfter,
        public readonly ?float $answeredAfter,
    ) {}

    public function talkSeconds(): ?float
    {
        return $this->answeredAfter === null ? null : $this->seconds - $this->answeredAfter;
    }
}
