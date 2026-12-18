<?php

namespace Reneknox\Sip\Scheduling;

use Closure;
use Revolt\EventLoop;

/**
 * One background timer that refreshes something before it expires; it never keeps the event loop alive.
 */
final class RefreshTimer
{
    private ?string $timer = null;

    /** @param Closure(): void $onDue */
    public function __construct(private readonly Closure $onDue) {}

    public function scheduleIn(float $seconds): void
    {
        $this->cancel();
        if ($seconds <= 0) {
            return;
        }

        $this->timer = EventLoop::unreference(EventLoop::delay($seconds, function (): void {
            $this->timer = null;
            ($this->onDue)();
        }));
    }

    public function cancel(): void
    {
        if ($this->timer !== null) {
            EventLoop::cancel($this->timer);
            $this->timer = null;
        }
    }
}
