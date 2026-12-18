<?php

namespace Reneknox\Sip\Transaction;

use Amp\Cancellation;
use Amp\DeferredFuture;
use Closure;
use Reneknox\Sip\Message\Request;
use Reneknox\Sip\Message\Response;

abstract class ClientTransaction extends Transaction
{
    /** @var DeferredFuture<Response> */
    private DeferredFuture $final;

    private bool $failedLocally = false;

    /** @var list<Closure(Response): void> */
    private array $provisionalListeners = [];

    /** @var list<Closure(Response): void> */
    private array $finalListeners = [];

    /** @param Closure(string): void $send */
    public function __construct(
        public readonly Request $request,
        Closure $send,
        Timers $timers,
        bool $reliable = false,
    ) {
        parent::__construct($send, $timers, $reliable);
        $this->final = new DeferredFuture;
    }

    abstract public function start(): void;

    abstract public function receive(Response $response): void;

    public static function keyFor(string $branch, string $method): string
    {
        return $branch.'|'.($method === 'ACK' ? 'INVITE' : $method);
    }

    public function key(): string
    {
        return self::keyFor((string) $this->request->branch(), $this->request->method);
    }

    /** @param Closure(Response): void $listener */
    public function onProvisional(Closure $listener): void
    {
        $this->provisionalListeners[] = $listener;
    }

    /** @param Closure(Response): void $listener */
    public function onFinal(Closure $listener): void
    {
        if ($this->final->isComplete()) {
            $listener($this->final->getFuture()->await());

            return;
        }

        $this->finalListeners[] = $listener;
    }

    public function awaitFinal(?Cancellation $cancellation = null): Response
    {
        return $this->final->getFuture()->await($cancellation);
    }

    public function failedLocally(): bool
    {
        return $this->failedLocally;
    }

    public function hasFinalResponse(): bool
    {
        return $this->final->isComplete();
    }

    public function transportFailed(): void
    {
        $this->failedLocally = true;
        $this->deliverFinal(Response::for($this->request, 503, reason: 'Transport Error'));
        $this->terminate();
    }

    protected function deliverProvisional(Response $response): void
    {
        foreach ($this->provisionalListeners as $listener) {
            $listener($response);
        }
    }

    protected function deliverFinal(Response $response): void
    {
        if ($this->final->isComplete()) {
            return;
        }

        $this->final->complete($response);
        foreach ($this->finalListeners as $listener) {
            $listener($response);
        }
    }

    protected function timedOut(): void
    {
        $this->failedLocally = true;
        $this->deliverFinal(Response::for($this->request, 408));
        $this->terminate();
    }
}
