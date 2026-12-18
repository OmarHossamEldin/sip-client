<?php

namespace Reneknox\Sip\Transaction;

use Closure;
use Reneknox\Sip\Transaction\Enums\TransactionState;
use Revolt\EventLoop;

abstract class Transaction
{
    protected TransactionState $state;

    /** @var array<string, string> */
    private array $timerIds = [];

    /** @var list<Closure(self): void> */
    private array $terminationListeners = [];

    /** @param Closure(string): void $send */
    public function __construct(
        protected readonly Closure $send,
        protected readonly Timers $timers,
        protected readonly bool $reliable = false,
    ) {
        $this->state = $this->initialState();
    }

    abstract public function key(): string;

    abstract protected function initialState(): TransactionState;

    public function state(): TransactionState
    {
        return $this->state;
    }

    public function isTerminated(): bool
    {
        return $this->state === TransactionState::Terminated;
    }

    /** @param Closure(self): void $listener */
    public function onTerminated(Closure $listener): void
    {
        $this->terminationListeners[] = $listener;
    }

    protected function waitUnlessReliable(float $seconds): float
    {
        return $this->reliable ? 0.0 : $seconds;
    }

    protected function transmit(string $data): void
    {
        ($this->send)($data);
    }

    protected function startTimer(string $name, float $seconds, Closure $callback): void
    {
        $this->stopTimer($name);
        $this->timerIds[$name] = EventLoop::delay($seconds, function () use ($name, $callback): void {
            unset($this->timerIds[$name]);
            if (! $this->isTerminated()) {
                $callback();
            }
        });
    }

    protected function stopTimer(string $name): void
    {
        if (isset($this->timerIds[$name])) {
            EventLoop::cancel($this->timerIds[$name]);
            unset($this->timerIds[$name]);
        }
    }

    protected function terminate(): void
    {
        if ($this->isTerminated()) {
            return;
        }

        $this->state = TransactionState::Terminated;
        foreach (array_keys($this->timerIds) as $name) {
            $this->stopTimer($name);
        }

        foreach ($this->terminationListeners as $listener) {
            $listener($this);
        }
    }
}
