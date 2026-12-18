<?php

namespace Reneknox\Sip\Transport;

use Amp\Dns\DnsRecord;
use Amp\Socket\InternetAddress;
use Amp\Socket\ResourceUdpSocket;
use Closure;
use Reneknox\Sip\Transport\Enums\Protocol;
use RuntimeException;

use function Amp\async;
use function Amp\Dns\resolve;
use function Amp\Socket\bindUdpSocket;

final class UdpTransport implements Transport
{
    /** @var null|Closure(string, string, int): void */
    private ?Closure $receiver = null;

    /** @var array<string, string> */
    private array $resolved = [];

    private function __construct(
        private readonly ResourceUdpSocket $socket,
        private readonly string $advertisedHost,
    ) {
        $this->socket->unreference();
        async($this->receiveLoop(...));
    }

    public static function bind(string $advertisedHost, int $port = 0, string $bindAddress = '0.0.0.0'): self
    {
        return new self(bindUdpSocket("{$bindAddress}:{$port}"), $advertisedHost);
    }

    public function protocol(): Protocol
    {
        return Protocol::Udp;
    }

    public function send(string $host, int $port, string $data): void
    {
        if ($port < 1 || $port > 65535) {
            throw new RuntimeException("Invalid port {$port}");
        }

        $this->socket->send(new InternetAddress($this->resolve($host), $port), $data);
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
        return $this->socket->getAddress()->getPort();
    }

    public function close(): void
    {
        $this->socket->close();
    }

    private function receiveLoop(): void
    {
        while (($datagram = $this->socket->receive()) !== null) {
            [$address, $data] = $datagram;
            if ($this->receiver !== null) {
                ($this->receiver)($data, $address->getAddress(), $address->getPort());
            }
        }
    }

    private function resolve(string $host): string
    {
        if (filter_var($host, FILTER_VALIDATE_IP) !== false) {
            return $host;
        }

        if (! isset($this->resolved[$host])) {
            $record = resolve($host, DnsRecord::A)[0] ?? null;
            if (! $record instanceof DnsRecord) {
                throw new RuntimeException("Cannot resolve {$host}");
            }
            $this->resolved[$host] = $record->getValue();
        }

        return $this->resolved[$host];
    }
}
