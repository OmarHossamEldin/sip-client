<?php

namespace Reneknox\Sip\Message;

use InvalidArgumentException;

final class NameAddress
{
    /** @param array<string, string|null> $parameters */
    public function __construct(
        public readonly Uri $uri,
        public readonly ?string $displayName = null,
        public readonly array $parameters = [],
    ) {}

    public static function parse(string $value): self
    {
        $value = trim($value);

        if (preg_match('/^(?:"((?:[^"\\\\]|\\\\.)*)"|([^<"]*?))\s*<([^>]*)>(.*)$/s', $value, $matches)) {
            $displayName = $matches[1] !== '' ? stripcslashes($matches[1]) : trim($matches[2]);

            return new self(Uri::parse($matches[3]), $displayName === '' ? null : $displayName, Parameters::parse($matches[4]));
        }

        if ($value === '') {
            throw new InvalidArgumentException('Empty name-addr');
        }

        [$uri, $parameters] = array_pad(explode(';', $value, 2), 2, '');

        return new self(Uri::parse($uri), null, Parameters::parse($parameters));
    }

    public function tag(): ?string
    {
        return $this->parameter('tag');
    }

    public function parameter(string $name): ?string
    {
        return $this->parameters[strtolower($name)] ?? null;
    }

    public function withTag(string $tag): self
    {
        return $this->withParameter('tag', $tag);
    }

    public function withParameter(string $name, ?string $value): self
    {
        return new self($this->uri, $this->displayName, [...$this->parameters, strtolower($name) => $value]);
    }

    public function withoutParameters(): self
    {
        return new self($this->uri, $this->displayName);
    }

    public function __toString(): string
    {
        $displayName = $this->displayName === null ? '' : '"'.addcslashes($this->displayName, '"\\').'" ';

        return "{$displayName}<{$this->uri}>".Parameters::render($this->parameters);
    }
}
