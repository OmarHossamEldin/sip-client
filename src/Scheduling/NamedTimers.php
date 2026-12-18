<?php

namespace Reneknox\Sip\Scheduling;

use Closure;
use Revolt\EventLoop;

/**
 * Timers known by name, so starting one again replaces it.
 */
final class NamedTimers
{
    /** @var array<string, string> */
    private array $timers = [];

    /** @param Closure(): void $callback */
    public function start(string $name, float $seconds, Closure $callback): void
    {
        $this->stop($name);
        $this->timers[$name] = EventLoop::delay($seconds, function () use ($name, $callback): void {
            unset($this->timers[$name]);
            $callback();
        });
    }

    public function stop(string $name): void
    {
        if (isset($this->timers[$name])) {
            EventLoop::cancel($this->timers[$name]);
            unset($this->timers[$name]);
        }
    }

    public function stopAll(): void
    {
        foreach (array_keys($this->timers) as $name) {
            $this->stop($name);
        }
    }
}
