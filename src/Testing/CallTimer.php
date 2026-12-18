<?php

namespace Reneknox\Sip\Testing;

use Reneknox\Sip\Call\Call;

final class CallTimer
{
    public ?float $ringingAt = null;

    public ?float $answeredAt = null;

    public ?float $endedAt = null;

    public function __construct(
        public readonly Call $call,
        public readonly float $startedAt,
    ) {}

    public function sample(float $origin, float $now): ?CallSample
    {
        $outcome = $this->call->outcome();
        if ($outcome === null) {
            return null;
        }

        $endedAt = $this->endedAt ??= $now;
        $answeredAt = $this->answeredAt ?? ($outcome->wasAnswered() ? $endedAt : null);

        return new CallSample(
            $this->call->isIncoming,
            $outcome,
            $this->startedAt - $origin,
            $endedAt - $this->startedAt,
            $this->ringingAt === null ? null : $this->ringingAt - $this->startedAt,
            $answeredAt === null ? null : $answeredAt - $this->startedAt,
        );
    }
}
