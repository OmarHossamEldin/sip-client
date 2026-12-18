<?php

namespace Reneknox\Sip\Transaction;

use Closure;
use Reneknox\Sip\Message\Request;
use Reneknox\Sip\Message\Response;

abstract class ServerTransaction extends Transaction
{
    protected ?Response $lastResponse = null;

    /** @param Closure(string): void $send */
    public function __construct(
        public readonly Request $request,
        Closure $send,
        Timers $timers,
        bool $reliable = false,
    ) {
        parent::__construct($send, $timers, $reliable);
    }

    abstract public function respond(Response $response): void;

    abstract public function receiveRetransmission(Request $request): void;

    public static function keyFor(Request $request): string
    {
        $via = $request->via();
        $method = $request->method === 'ACK' ? 'INVITE' : $request->method;

        return implode('|', [(string) $via->branch(), $via->sentBy(), $method]);
    }

    public function key(): string
    {
        return self::keyFor($this->request);
    }

    public function lastResponse(): ?Response
    {
        return $this->lastResponse;
    }

    public function hasFinalResponse(): bool
    {
        return $this->lastResponse !== null && $this->lastResponse->isFinal();
    }

    public function respondWith(int $status, ?string $toTag = null): Response
    {
        $response = Response::for($this->request, $status, $toTag);
        $this->respond($response);

        return $response;
    }

    protected function sendResponse(Response $response): void
    {
        $this->lastResponse = $response;
        $this->transmit((string) $response);
    }
}
