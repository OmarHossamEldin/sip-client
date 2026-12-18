<?php

namespace Reneknox\Sip\Transaction;

final class Timers
{
    public function __construct(
        public readonly float $t1 = 0.5,
        public readonly float $t2 = 4.0,
        public readonly float $t4 = 5.0,
        public readonly float $d = 32.0,
    ) {}

    public function transactionTimeout(): float
    {
        return 64 * $this->t1;
    }

    public function nextRetransmitInterval(float $current): float
    {
        return min($current * 2, $this->t2);
    }
}
