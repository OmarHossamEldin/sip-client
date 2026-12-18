<?php

namespace Reneknox\Sip\Transport;

use Amp\Future;
use Amp\Socket\BindContext;
use Amp\Socket\ConnectContext;
use Amp\Socket\DnsSocketConnector;
use Amp\Socket\InternetAddress;
use Amp\Socket\ResourceServerSocket;
use Amp\Socket\ResourceSocket;
use Amp\Socket\Socket;
use Closure;
use Reneknox\Sip\Transport\Enums\Protocol;
use RuntimeException;
use Throwable;

use function Amp\async;
use function Amp\Socket\listen;

final class StreamTransport implements Transport
{
    private const CONNECT_TIMEOUT_SECONDS = 10;

    /** @var null|Closure(string, string, int): void */
    private ?Closure $receiver = null;

    /** @var array<string, Socket> */
    private array $connections = [];

    /** @var array<string, Future<null>> */
    private array $connecting = [];

    private bool $closed = false;

    private readonly DnsSocketConnector $connector;

    private function __construct(
        private readonly Protocol $protocol,
        private readonly string $advertisedHost,
        private readonly int $advertisedPort,
        private readonly TlsOptions $tls,
        private readonly ?ResourceServerSocket $server,
    ) {
        $this->connector = new DnsSocketConnector;
        if ($this->server !== null) {
            $this->server->unreference();
            async($this->acceptLoop(...));
        }
    }

    public static function tcp(string $advertisedHost, int $port = 0, string $bindAddress = '0.0.0.0'): self
    {
        $server = listen("{$bindAddress}:{$port}");

        return new self(Protocol::Tcp, $advertisedHost, self::portOf($server), new TlsOptions, $server);
    }

    public static function tls(string $advertisedHost, TlsOptions $tls = new TlsOptions, int $port = 0, string $bindAddress = '0.0.0.0'): self
    {
        $serverContext = $tls->serverContext();
        if ($serverContext === null) {
            return new self(Protocol::Tls, $advertisedHost, $port ?: Protocol::Tls->defaultPort(), $tls, null);
        }

        $server = listen("{$bindAddress}:{$port}", (new BindContext)->withTlsContext($serverContext));

        return new self(Protocol::Tls, $advertisedHost, self::portOf($server), $tls, $server);
    }

    public function protocol(): Protocol
    {
        return $this->protocol;
    }

    public function send(string $host, int $port, string $data): void
    {
        if ($this->closed) {
            throw new RuntimeException('The transport is closed');
        }

        $socket = $this->connectionTo($host, $port);

        try {
            $socket->write($data);
        } catch (Throwable $error) {
            $this->forget($socket);
            $socket->close();

            throw new RuntimeException("Cannot send to {$host}:{$port}: {$error->getMessage()}", previous: $error);
        }
    }

    public function onReceive(Closure $receiver): void
    {
        $this->receiver = $receiver;
    }

    public function localHost(): string
    {
        return $this->advertisedHost;
    }

    public function localPort(): int
    {
        return $this->advertisedPort;
    }

    public function connectionCount(): int
    {
        return count(array_unique(array_map('spl_object_id', $this->connections)));
    }

    public function close(): void
    {
        $this->closed = true;
        $this->server?->close();

        foreach ($this->connections as $socket) {
            $socket->close();
        }

        $this->connections = [];
    }

    private function connectionTo(string $host, int $port): Socket
    {
        $key = self::key($host, $port);
        $existing = $this->connections[$key] ?? null;
        if ($existing !== null && ! $existing->isClosed()) {
            return $existing;
        }

        $pending = $this->connecting[$key] ?? async(fn () => $this->connectAndTrack($host, $port, $key));
        $this->connecting[$key] = $pending;
        $pending->await();

        return $this->connections[$key] ?? throw new RuntimeException("The connection to {$host}:{$port} closed while opening");
    }

    private function connectAndTrack(string $host, int $port, string $key): void
    {
        try {
            $this->track($this->open($host, $port), $key);

        } catch (Throwable $error) {
            throw new RuntimeException("Cannot connect to {$host}:{$port} over {$this->protocol->value}: {$error->getMessage()}", previous: $error);
        } finally {
            unset($this->connecting[$key]);
        }
    }

    private function open(string $host, int $port): Socket
    {
        $context = (new ConnectContext)->withConnectTimeout(self::CONNECT_TIMEOUT_SECONDS);
        $address = "tcp://{$host}:{$port}";

        if ($this->protocol !== Protocol::Tls) {
            return $this->connector->connect($address, $context);
        }

        $socket = $this->connector->connect($address, $context->withTlsContext($this->tls->clientContext($host)));
        $socket->setupTls();

        return $socket;
    }

    private function acceptLoop(): void
    {
        while ($this->server !== null && ($socket = $this->server->accept()) !== null) {
            async(fn () => $this->admit($socket));
        }
    }

    private function admit(Socket $socket): void
    {
        try {
            if ($this->protocol === Protocol::Tls) {
                $socket->setupTls();
            }
        } catch (Throwable) {
            $socket->close();

            return;
        }

        $this->track($socket);
    }

    private function track(Socket $socket, ?string $requestedKey = null): void
    {
        if ($socket instanceof ResourceSocket) {
            $socket->unreference();
        }

        $remote = $socket->getRemoteAddress();
        if ($remote instanceof InternetAddress) {
            $this->connections[self::key($remote->getAddress(), $remote->getPort())] = $socket;
        }

        if ($requestedKey !== null) {
            $this->connections[$requestedKey] = $socket;
        }

        async(fn () => $this->readLoop($socket));
    }

    private function readLoop(Socket $socket): void
    {
        $remote = $socket->getRemoteAddress();
        $host = $remote instanceof InternetAddress ? $remote->getAddress() : '';
        $port = $remote instanceof InternetAddress ? $remote->getPort() : 0;
        $framer = new MessageFramer;

        try {
            while (($chunk = $socket->read()) !== null) {
                foreach ($framer->push($chunk) as $message) {
                    if ($this->receiver !== null) {
                        ($this->receiver)($message, $host, $port);
                    }
                }
            }
        } catch (Throwable) {
            $socket->close();
        } finally {
            $this->forget($socket);
        }
    }

    private function forget(Socket $socket): void
    {
        foreach ($this->connections as $key => $known) {
            if ($known === $socket) {
                unset($this->connections[$key]);
            }
        }
    }

    private static function key(string $host, int $port): string
    {
        return strtolower($host).':'.$port;
    }

    private static function portOf(ResourceServerSocket $server): int
    {
        $address = $server->getAddress();

        return $address instanceof InternetAddress ? $address->getPort() : 0;
    }
}
