<?php

namespace Tests\Support;

use Amp\Socket\BindContext;
use Amp\Socket\Certificate;
use Amp\Socket\ConnectContext;
use Amp\Socket\InternetAddress;
use Amp\Socket\ResourceServerSocket;
use Amp\Socket\ServerTlsContext;
use Amp\Socket\Socket;
use Closure;
use Reneknox\Sip\Message\Parser;
use Reneknox\Sip\Message\Request;
use Reneknox\Sip\Message\Response;
use Reneknox\Sip\Transport\MessageFramer;
use Throwable;

use function Amp\async;
use function Amp\Socket\connect;
use function Amp\Socket\listen;

final class LoopbackServer
{
    /** @var list<string> */
    public array $received = [];

    /** @var list<Socket> */
    public array $connections = [];

    private readonly ResourceServerSocket $server;

    /** @param null|Closure(string, Socket, self): void $onMessage */
    public function __construct(
        private readonly ?Closure $onMessage = null,
        private readonly bool $tls = false,
    ) {
        $context = new BindContext;
        if ($tls) {
            [$certificate, $key] = selfSignedCertificate();
            $context = $context->withTlsContext((new ServerTlsContext)->withDefaultCertificate(new Certificate($certificate, $key)));
        }

        $this->server = listen('127.0.0.1:0', $context);
        async($this->acceptLoop(...));
    }

    public static function answeringEverything(bool $tls = false): self
    {
        return new self(function (string $message, Socket $socket): void {
            $request = Parser::parse($message);
            if ($request instanceof Request && $request->method !== 'ACK') {
                $socket->write((string) Response::for($request, 200, 'loopback'));
            }
        }, $tls);
    }

    public function port(): int
    {
        $address = $this->server->getAddress();

        return $address instanceof InternetAddress ? $address->getPort() : 0;
    }

    public function connectTo(int $port): Socket
    {
        $socket = connect("tcp://127.0.0.1:{$port}", new ConnectContext);
        async(fn () => $this->readLoop($socket));

        return $socket;
    }

    /** @return list<Request|Response> */
    public function receivedMessages(): array
    {
        return array_values(array_filter(array_map(fn (string $raw) => Parser::parse($raw), $this->received)));
    }

    public function close(): void
    {
        $this->server->close();
        foreach ($this->connections as $socket) {
            $socket->close();
        }
    }

    private function acceptLoop(): void
    {
        while (($socket = $this->server->accept()) !== null) {
            $this->connections[] = $socket;
            async(function () use ($socket): void {
                try {
                    if ($this->tls) {
                        $socket->setupTls();
                    }
                    $this->readLoop($socket);
                } catch (Throwable) {
                    $socket->close();
                }
            });
        }
    }

    private function readLoop(Socket $socket): void
    {
        $framer = new MessageFramer;
        while (($chunk = $socket->read()) !== null) {
            foreach ($framer->push($chunk) as $message) {
                $this->received[] = $message;
                if ($this->onMessage !== null) {
                    ($this->onMessage)($message, $socket, $this);
                }
            }
        }
    }
}
