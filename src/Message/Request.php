<?php

namespace Reneknox\Sip\Message;

use Reneknox\Sip\Message\Enums\Method;

final class Request extends SipMessage
{
    public function __construct(
        public readonly string $method,
        public readonly Uri $uri,
        Headers $headers,
        string $body = '',
    ) {
        parent::__construct($headers, $body);
    }

    public static function create(Method|string $method, Uri $uri): self
    {
        return new self($method instanceof Method ? $method->value : $method, $uri, Headers::from([]));
    }

    public function is(Method $method): bool
    {
        return $this->method === $method->value;
    }

    public function knownMethod(): ?Method
    {
        return Method::tryFrom($this->method);
    }

    public function branch(): ?string
    {
        return $this->via()->branch();
    }

    public function withMethod(Method $method): self
    {
        return new self($method->value, $this->uri, $this->headers, $this->body);
    }

    public function withUri(Uri $uri): self
    {
        return new self($this->method, $uri, $this->headers, $this->body);
    }

    public function withTopVia(Via $via): self
    {
        $vias = $this->headerValues('Via');
        $vias[0] = (string) $via;

        return $this->withHeaderValues('Via', $vias);
    }

    public function startLine(): string
    {
        return "{$this->method} {$this->uri} SIP/2.0";
    }

    protected function withParts(Headers $headers, string $body): static
    {
        return new self($this->method, $this->uri, $headers, $body);
    }
}
