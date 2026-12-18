<?php

namespace Reneknox\Sip\Testing;

final class Timing
{
    /** @param list<float> $seconds */
    private function __construct(private readonly array $seconds) {}

    /** @param array<float> $seconds */
    public static function of(array $seconds): self
    {
        sort($seconds);

        return new self($seconds);
    }

    public function count(): int
    {
        return count($this->seconds);
    }

    public function min(): ?float
    {
        return $this->seconds[0] ?? null;
    }

    public function max(): ?float
    {
        return $this->seconds === [] ? null : $this->seconds[count($this->seconds) - 1];
    }

    public function average(): ?float
    {
        return $this->seconds === [] ? null : array_sum($this->seconds) / count($this->seconds);
    }

    public function median(): ?float
    {
        return $this->percentile(50);
    }

    public function percentile(float $percent): ?float
    {
        if ($this->seconds === []) {
            return null;
        }

        $rank = (int) ceil(max(0.0, min(100.0, $percent)) / 100 * count($this->seconds));

        return $this->seconds[max(0, $rank - 1)];
    }
}
