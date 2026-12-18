<?php

namespace Reneknox\Sip\Message;

use InvalidArgumentException;

final class Via
{
    public const MAGIC_COOKIE = 'z9hG4bK';

    /** @param array<string, string|null> $parameters */
    public function __construct(
        public readonly string $host,
        public readonly ?int $port,
        public readonly array $parameters = [],
        public readonly string $transport = 'UDP',
    ) {}

    public static function create(string $host, int $port, string $branch, string $transport = 'UDP'): self
    {
        return new self($host, $port, ['rport' => null, 'branch' => $branch], strtoupper($transport));
    }

    public static function newBranch(): string
    {
        return self::MAGIC_COOKIE.bin2hex(random_bytes(16));
    }

    public static function parse(string $value): self
    {
        if (! preg_match('/^SIP\s*\/\s*2\.0\s*\/\s*(\w+)\s+(\[[^\]]+\]|[^;:\s]+)(?::(\d+))?\s*((?:;.*)?)$/i', trim($value), $matches)) {
            throw new InvalidArgumentException("Invalid Via: {$value}");
        }

        return new self(
            host: $matches[2],
            port: $matches[3] === '' ? null : (int) $matches[3],
            parameters: Parameters::parse($matches[4]),
            transport: strtoupper($matches[1]),
        );
    }

    public function branch(): ?string
    {
        return $this->parameters['branch'] ?? null;
    }

    public function sentBy(): string
    {
        return $this->port === null ? $this->host : "{$this->host}:{$this->port}";
    }

    public function withParameter(string $name, ?string $value): self
    {
        return new self($this->host, $this->port, [...$this->parameters, strtolower($name) => $value], $this->transport);
    }

    public function withReceivedFrom(string $host, int $port): self
    {
        $via = $this->host === $host ? $this : $this->withParameter('received', $host);

        return array_key_exists('rport', $this->parameters)
            ? $via->withParameter('received', $host)->withParameter('rport', (string) $port)
            : $via;
    }

    public function responseHost(): string
    {
        return $this->parameters['received'] ?? $this->host;
    }

    public function responsePort(): int
    {
        $rport = $this->parameters['rport'] ?? null;

        return $rport !== null && $rport !== '' ? (int) $rport : ($this->port ?? ($this->transport === 'TLS' ? 5061 : 5060));
    }

    public function __toString(): string
    {
        return "SIP/2.0/{$this->transport} {$this->sentBy()}".Parameters::render($this->parameters);
    }
}
