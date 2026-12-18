<?php

namespace Reneknox\Sip\Message;

use InvalidArgumentException;

final class Uri
{
    /** @param array<string, string|null> $parameters */
    public function __construct(
        public readonly ?string $user,
        public readonly string $host,
        public readonly ?int $port = null,
        public readonly array $parameters = [],
        public readonly string $scheme = 'sip',
    ) {}

    public static function parse(string $uri): self
    {
        $pattern = '/^(sips?):(?:([^@]+)@)?(\[[^\]]+\]|[^;?:]+)(?::(\d+))?((?:;[^;?]*)*)(?:\?.*)?$/i';
        if (! preg_match($pattern, trim($uri), $matches)) {
            throw new InvalidArgumentException("Invalid SIP URI: {$uri}");
        }

        return new self(
            user: $matches[2] === '' ? null : $matches[2],
            host: $matches[3],
            port: $matches[4] === '' ? null : (int) $matches[4],
            parameters: Parameters::parse($matches[5]),
            scheme: strtolower($matches[1]),
        );
    }

    public static function forTarget(string $target, string $defaultHost): self
    {
        if (preg_match('/^sips?:/i', $target)) {
            return self::parse($target);
        }

        return str_contains($target, '@') ? self::parse("sip:{$target}") : new self($target, $defaultHost);
    }

    public function parameter(string $name): ?string
    {
        return $this->parameters[strtolower($name)] ?? null;
    }

    public function hasParameter(string $name): bool
    {
        return array_key_exists(strtolower($name), $this->parameters);
    }

    public function withParameter(string $name, ?string $value): self
    {
        return new self($this->user, $this->host, $this->port, [...$this->parameters, strtolower($name) => $value], $this->scheme);
    }

    public function withoutUser(): self
    {
        return new self(null, $this->host, $this->port, $this->parameters, $this->scheme);
    }

    public function hostPort(): string
    {
        return $this->port === null ? $this->host : "{$this->host}:{$this->port}";
    }

    public function __toString(): string
    {
        $user = $this->user === null ? '' : "{$this->user}@";

        return "{$this->scheme}:{$user}{$this->hostPort()}".Parameters::render($this->parameters);
    }
}
