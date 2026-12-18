<?php

namespace Reneknox\Sip\UserAgent;

use Closure;
use Reneknox\Sip\Call\Call;
use Reneknox\Sip\Messaging\IncomingMessage;
use Throwable;

use function Amp\async;

/**
 * Tells the application what happened, running listeners in the background and reporting what they throw.
 */
final class EventHub
{
    /** @var list<Closure(Call): void> */
    private array $incomingCallListeners = [];

    /** @var list<Closure(IncomingMessage): void> */
    private array $messageListeners = [];

    /** @var list<Closure(Throwable): void> */
    private array $errorListeners = [];

    /** @param Closure(Call): void $listener */
    public function onIncomingCall(Closure $listener): void
    {
        $this->incomingCallListeners[] = $listener;
    }

    public function hasIncomingCallListeners(): bool
    {
        return $this->incomingCallListeners !== [];
    }

    public function incomingCall(Call $call): void
    {
        foreach ($this->incomingCallListeners as $listener) {
            $this->defer(fn () => $listener($call));
        }
    }

    /** @param Closure(IncomingMessage): void $listener */
    public function onMessage(Closure $listener): void
    {
        $this->messageListeners[] = $listener;
    }

    public function message(IncomingMessage $message): void
    {
        foreach ($this->messageListeners as $listener) {
            $this->defer(fn () => $listener($message));
        }
    }

    /** @param Closure(Throwable): void $listener */
    public function onError(Closure $listener): void
    {
        $this->errorListeners[] = $listener;
    }

    public function reportError(Throwable $error): void
    {
        if ($this->errorListeners === []) {
            trigger_error(UserAgent::NAME.': '.$error->getMessage(), E_USER_WARNING);

            return;
        }

        foreach ($this->errorListeners as $listener) {
            $listener($error);
        }
    }

    public function defer(Closure $task): void
    {
        async(function () use ($task): void {
            try {
                $task();
            } catch (Throwable $error) {
                $this->reportError($error);
            }
        });
    }
}
