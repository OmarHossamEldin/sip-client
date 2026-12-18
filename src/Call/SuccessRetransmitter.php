<?php

namespace Reneknox\Sip\Call;

use Closure;
use Reneknox\Sip\Message\Response;
use Reneknox\Sip\Transaction\Timers;
use Revolt\EventLoop;

/**
 * Resends a 2xx to an INVITE until the ACK arrives, backing off like timer G (RFC 3261 13.3.1.4).
 */
final class SuccessRetransmitter
{
    private ?string $timer = null;

    /** @param Closure(Response): void $send */
    public function __construct(
        private readonly Closure $send,
        private readonly Timers $timers,
    ) {}

    /** @param Closure(): void $onTimeout called when no ACK came within the transaction timeout */
    public function start(Response $success, Closure $onTimeout): void
    {
        $this->stop();
        $deadline = microtime(true) + $this->timers->transactionTimeout();

        $schedule = function (float $interval) use (&$schedule, $success, $deadline, $onTimeout): void {
            $this->timer = EventLoop::delay($interval, function () use (&$schedule, $interval, $success, $deadline, $onTimeout): void {
                $this->timer = null;
                if (microtime(true) >= $deadline) {
                    $onTimeout();

                    return;
                }

                ($this->send)($success);
                $schedule($this->timers->nextRetransmitInterval($interval));
            });
        };

        $schedule($this->timers->t1);
    }

    public function stop(): void
    {
        if ($this->timer !== null) {
            EventLoop::cancel($this->timer);
            $this->timer = null;
        }
    }
}
