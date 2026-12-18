<?php

namespace Reneknox\Sip\Transport;

use Amp\Future;
use Amp\Socket\InternetAddress;
use Amp\Socket\Socket;
use Closure;
use RuntimeException;

use function Amp\async;

/**
 * Open connections by remote address: reused while they last, opened once even when many senders ask at the same time.
 */
final class ConnectionPool
{
    /** @var array<string, Socket> */
    private array $connections = [];

    /** @var array<string, Future<null>> */
    private array $connecting = [];

    /**
     * @param  Closure(string, int): Socket  $open  opens a new connection to a host and port
     * @param  Closure(Socket): void  $onAdded  called for every connection that joins the pool
     */
    public function __construct(
        private readonly Closure $open,
        private readonly Closure $onAdded,
    ) {}

    public function to(string $host, int $port): Socket
    {
        $key = self::key($host, $port);
        $existing = $this->connections[$key] ?? null;
        if ($existing !== null && ! $existing->isClosed()) {
            return $existing;
        }

        $pending = $this->connecting[$key] ?? async(function () use ($host, $port, $key): void {
            try {
                $this->add(($this->open)($host, $port), $key);
            } finally {
                unset($this->connecting[$key]);
            }
        });
        $this->connecting[$key] = $pending;
        $pending->await();

        return $this->connections[$key] ?? throw new RuntimeException("The connection to {$host}:{$port} closed while opening");
    }

    /** Adds a connection under its remote address, and also under the address it was asked for when that differs. */
    public function add(Socket $socket, ?string $requestedKey = null): void
    {
        $remote = $socket->getRemoteAddress();
        if ($remote instanceof InternetAddress) {
            $this->connections[self::key($remote->getAddress(), $remote->getPort())] = $socket;
        }

        if ($requestedKey !== null) {
            $this->connections[$requestedKey] = $socket;
        }

        ($this->onAdded)($socket);
    }

    public function remove(Socket $socket): void
    {
        foreach ($this->connections as $key => $known) {
            if ($known === $socket) {
                unset($this->connections[$key]);
            }
        }
    }

    public function count(): int
    {
        return count(array_unique(array_map('spl_object_id', $this->connections)));
    }

    public function closeAll(): void
    {
        foreach ($this->connections as $socket) {
            $socket->close();
        }

        $this->connections = [];
    }

    private static function key(string $host, int $port): string
    {
        return strtolower($host).':'.$port;
    }
}
