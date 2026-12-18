<?php

namespace Reneknox\Sip\Testing;

/**
 * Monotonic time for measurements, and how measurements are written as milliseconds.
 */
final class Clock
{
    public static function now(): float
    {
        return hrtime(true) / 1e9;
    }

    public static function milliseconds(?float $seconds, string $missing = ''): string
    {
        return $seconds === null ? $missing : number_format($seconds * 1000, 1, '.', '');
    }
}
