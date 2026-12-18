<?php

namespace Tests\Support;

use Closure;
use Reneknox\Sip\Message\Parser;
use Reneknox\Sip\Message\Request;
use Reneknox\Sip\Message\Response;
use Reneknox\Sip\Message\SipMessage;
use Reneknox\Sip\Transport\Enums\Protocol;
use Reneknox\Sip\Transport\Transport;
use Revolt\EventLoop;
use RuntimeException;

final class FakeTransport implements Transport
{
    public const LOCAL_HOST = '192.0.2.10';

    public const LOCAL_PORT = 5062;

    /** @var list<array{host: string, port: int, data: string}> */
    public array $sent = [];

    public bool $closed = false;

    public bool $unreachable = false;

    public Protocol $protocol = Protocol::Udp;

    private ?Closure $receiver = null;

    private ?Closure $peer = null;

    public function protocol(): Protocol
    {
        return $this->protocol;
    }

    public function send(string $host, int $port, string $data): void
    {
        if ($this->unreachable) {
            throw new RuntimeException('Network is unreachable');
        }

        $this->sent[] = ['host' => $host, 'port' => $port, 'data' => $data];

        if ($this->peer !== null) {
            $peer = $this->peer;
            EventLoop::queue(fn () => $peer($data, $host, $port));
        }
    }

    public function onReceive(Closure $receiver): void
    {
        $this->receiver = $receiver;
    }

    public function connectTo(Closure $peer): void
    {
        $this->peer = $peer;
    }

    public function deliver(SipMessage|string $message, string $host = ScriptedPbx::HOST, int $port = ScriptedPbx::PORT): void
    {
        if ($this->receiver !== null && ! $this->closed) {
            ($this->receiver)((string) $message, $host, $port);
        }
    }

    public function deliverLater(SipMessage|string $message, string $host = ScriptedPbx::HOST, int $port = ScriptedPbx::PORT): void
    {
        EventLoop::queue(fn () => $this->deliver($message, $host, $port));
    }

    public function localHost(): string
    {
        return self::LOCAL_HOST;
    }

    public function localPort(): int
    {
        return self::LOCAL_PORT;
    }

    public function close(): void
    {
        $this->closed = true;
    }

    /** @return list<Request|Response> */
    public function sentMessages(): array
    {
        return array_values(array_filter(array_map(fn (array $packet) => Parser::parse($packet['data']), $this->sent)));
    }

    /** @return list<Request> */
    public function sentRequests(?string $method = null): array
    {
        return array_values(array_filter(
            $this->sentMessages(),
            fn ($message) => $message instanceof Request && ($method === null || $message->method === $method),
        ));
    }

    /** @return list<Response> */
    public function sentResponses(?int $status = null): array
    {
        return array_values(array_filter(
            $this->sentMessages(),
            fn ($message) => $message instanceof Response && ($status === null || $message->status === $status),
        ));
    }

    /** @return list<string> */
    public function sentMethods(): array
    {
        return array_map(fn (Request $request) => $request->method, $this->sentRequests());
    }

    /** @return list<int> */
    public function sentStatuses(): array
    {
        return array_map(fn (Response $response) => $response->status, $this->sentResponses());
    }
}
