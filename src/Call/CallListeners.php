<?php

namespace Reneknox\Sip\Call;

use Closure;

/**
 * Listeners for a call's events; each one runs in the background so a slow listener never stalls signalling.
 */
final class CallListeners
{
    /** @var array<string, list<Closure>> */
    private array $listeners = [];

    /** @param Closure(Closure): void $defer */
    public function __construct(private readonly Closure $defer) {}

    public function add(string $event, Closure $listener): void
    {
        $this->listeners[$event][] = $listener;
    }

    public function emit(string $event, mixed ...$arguments): void
    {
        foreach ($this->listeners[$event] ?? [] as $listener) {
            ($this->defer)(fn () => $listener(...$arguments));
        }
    }
}
