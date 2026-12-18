<?php

namespace Reneknox\Sip\Transaction;

use Closure;
use InvalidArgumentException;
use Reneknox\Sip\Message\Parser;
use Reneknox\Sip\Message\Request;
use Reneknox\Sip\Message\Response;
use Reneknox\Sip\Message\SipMessage;
use Reneknox\Sip\Message\Via;
use Reneknox\Sip\Transport\Transport;
use Throwable;

final class TransactionLayer
{
    /** @var array<string, ClientTransaction> */
    private array $clientTransactions = [];

    /** @var array<string, ServerTransaction> */
    private array $serverTransactions = [];

    /** @var null|Closure(Request, ?ServerTransaction): void */
    private ?Closure $requestHandler = null;

    /** @var null|Closure(Response): void */
    private ?Closure $strayResponseHandler = null;

    /** @var list<Closure(string, string): void> */
    private array $traceListeners = [];

    /** @var array<string, array{string, int}> */
    private array $responseRoutes = [];

    /** @var list<Closure(ClientTransaction): void> */
    private array $clientTransactionListeners = [];

    private readonly bool $reliable;

    public function __construct(
        private readonly Transport $transport,
        private readonly Timers $timers,
    ) {
        $this->reliable = $transport->protocol()->isReliable();
        $this->transport->onReceive($this->receive(...));
    }

    /** @param Closure(Request, ?ServerTransaction): void $handler */
    public function onRequest(Closure $handler): void
    {
        $this->requestHandler = $handler;
    }

    /** @param Closure(Response): void $handler */
    public function onStrayResponse(Closure $handler): void
    {
        $this->strayResponseHandler = $handler;
    }

    /** @param Closure(string $direction, string $data): void $listener */
    public function onTrace(Closure $listener): void
    {
        $this->traceListeners[] = $listener;
    }

    /** @param Closure(string $direction, string $data): void $listener */
    public function removeTraceListener(Closure $listener): void
    {
        $this->traceListeners = array_values(array_filter($this->traceListeners, fn (Closure $existing) => $existing !== $listener));
    }

    /** @param Closure(ClientTransaction): void $listener */
    public function onClientTransaction(Closure $listener): void
    {
        $this->clientTransactionListeners[] = $listener;
    }

    public function timers(): Timers
    {
        return $this->timers;
    }

    public function startClientTransaction(Request $request, string $host, int $port): ClientTransaction
    {
        $send = fn (string $data) => $this->transmit($host, $port, $data);
        $transaction = $request->method === 'INVITE'
            ? new InviteClientTransaction($request, $send, $this->timers, $this->reliable)
            : new NonInviteClientTransaction($request, $send, $this->timers, $this->reliable);

        $this->clientTransactions[$transaction->key()] = $transaction;
        $transaction->onTerminated(function (Transaction $terminated): void {
            unset($this->clientTransactions[$terminated->key()]);
        });

        foreach ($this->clientTransactionListeners as $listener) {
            $listener($transaction);
        }

        try {
            $transaction->start();
        } catch (Throwable) {
            $transaction->transportFailed();
        }

        return $transaction;
    }

    public function sendStateless(SipMessage $message, string $host, int $port): void
    {
        $this->transmit($host, $port, (string) $message);
    }

    public function sendRaw(string $data, string $host, int $port): void
    {
        $this->transmit($host, $port, $data);
    }

    public function sendResponse(Response $response): void
    {
        [$host, $port] = $this->responseRouteFor($response->via());
        $this->transmit($host, $port, (string) $response);
    }

    public function findInviteServerTransaction(Request $cancel): ?InviteServerTransaction
    {
        $via = $cancel->via();
        $transaction = $this->serverTransactions[implode('|', [(string) $via->branch(), $via->sentBy(), 'INVITE'])] ?? null;

        return $transaction instanceof InviteServerTransaction ? $transaction : null;
    }

    public function receive(string $data, string $host, int $port): void
    {
        $this->trace('in', $data);
        $message = Parser::parse($data);
        if ($message === null || ! $message->hasValidIdentity()) {
            return;
        }

        if ($message instanceof Response) {
            $this->receiveResponse($message);

            return;
        }

        try {
            $request = $message->withTopVia($message->via()->withReceivedFrom($host, $port));
        } catch (InvalidArgumentException) {
            return;
        }

        $this->receiveRequest($request, $host, $port);
    }

    private function receiveResponse(Response $response): void
    {
        $key = ClientTransaction::keyFor((string) $response->via()->branch(), $response->cseq()->method);
        $transaction = $this->clientTransactions[$key] ?? null;

        if ($transaction !== null) {
            $transaction->receive($response);
        } elseif ($this->strayResponseHandler !== null) {
            ($this->strayResponseHandler)($response);
        }
    }

    private function receiveRequest(Request $request, string $sourceHost, int $sourcePort): void
    {
        $existing = $this->serverTransactions[ServerTransaction::keyFor($request)] ?? null;
        if ($existing !== null && ! $existing->isTerminated()) {
            $existing->receiveRetransmission($request);

            return;
        }

        if ($request->method === 'ACK') {
            $this->dispatch($request, null);

            return;
        }

        $via = $request->via();
        $routeKey = self::routeKey($via);
        if ($this->reliable) {
            $this->responseRoutes[$routeKey] = [$sourceHost, $sourcePort];
        }

        [$host, $port] = $this->responseRouteFor($via);
        $send = fn (string $data) => $this->transmit($host, $port, $data);
        $transaction = $request->method === 'INVITE'
            ? new InviteServerTransaction($request, $send, $this->timers, $this->reliable)
            : new NonInviteServerTransaction($request, $send, $this->timers, $this->reliable);

        $this->serverTransactions[$transaction->key()] = $transaction;
        $transaction->onTerminated(function (Transaction $terminated) use ($routeKey): void {
            unset($this->serverTransactions[$terminated->key()], $this->responseRoutes[$routeKey]);
        });

        if ($transaction instanceof InviteServerTransaction) {
            $transaction->respondWith(100);
        }

        $this->dispatch($request, $transaction);
    }

    /** @return array{string, int} */
    private function responseRouteFor(Via $via): array
    {
        return $this->responseRoutes[self::routeKey($via)] ?? [$via->responseHost(), $via->responsePort()];
    }

    private static function routeKey(Via $via): string
    {
        return $via->branch().'|'.$via->sentBy();
    }

    private function dispatch(Request $request, ?ServerTransaction $transaction): void
    {
        if ($this->requestHandler !== null) {
            ($this->requestHandler)($request, $transaction);
        }
    }

    private function transmit(string $host, int $port, string $data): void
    {
        $this->trace('out', $data);
        $this->transport->send($host, $port, $data);
    }

    private function trace(string $direction, string $data): void
    {
        foreach ($this->traceListeners as $listener) {
            $listener($direction, $data);
        }
    }
}
