<?php

namespace Reneknox\Sip\Message;

use InvalidArgumentException;

abstract class SipMessage
{
    public function __construct(
        public readonly Headers $headers,
        public readonly string $body = '',
    ) {}

    abstract public function startLine(): string;

    abstract protected function withParts(Headers $headers, string $body): static;

    public function header(string $name): ?string
    {
        return $this->headers->get($name);
    }

    /** @return list<string> */
    public function headerValues(string $name): array
    {
        return $this->headers->all($name);
    }

    public function hasHeader(string $name): bool
    {
        return $this->headers->has($name);
    }

    public function withHeader(string $name, string $value): static
    {
        return $this->withParts($this->headers->with($name, $value), $this->body);
    }

    /** @param list<string> $values */
    public function withHeaderValues(string $name, array $values): static
    {
        $headers = $values === [] ? $this->headers->without($name) : $this->headers->with($name, $values);

        return $this->withParts($headers, $this->body);
    }

    public function withAddedHeader(string $name, string $value): static
    {
        return $this->withParts($this->headers->withAdded($name, $value), $this->body);
    }

    public function withoutHeader(string $name): static
    {
        return $this->withParts($this->headers->without($name), $this->body);
    }

    public function withBody(string $body, ?string $contentType = null): static
    {
        $headers = $contentType === null ? $this->headers : $this->headers->with('Content-Type', $contentType);

        return $this->withParts($body === '' ? $headers->without('Content-Type') : $headers, $body);
    }

    public function via(): Via
    {
        return Via::parse($this->required('Via'));
    }

    /** @return list<Via> */
    public function vias(): array
    {
        return array_map(fn (string $via) => Via::parse($via), $this->headerValues('Via'));
    }

    public function callId(): string
    {
        return $this->required('Call-ID');
    }

    public function cseq(): CSeq
    {
        return CSeq::parse($this->required('CSeq'));
    }

    public function from(): NameAddress
    {
        return NameAddress::parse($this->required('From'));
    }

    public function to(): NameAddress
    {
        return NameAddress::parse($this->required('To'));
    }

    public function contact(): ?NameAddress
    {
        $contact = $this->header('Contact');

        return $contact === null || trim($contact) === '*' ? null : NameAddress::parse($contact);
    }

    /** @return list<NameAddress> */
    public function contacts(): array
    {
        return array_map(
            fn (string $contact) => NameAddress::parse($contact),
            array_values(array_filter($this->headerValues('Contact'), fn (string $contact) => trim($contact) !== '*')),
        );
    }

    public function contentType(): ?string
    {
        $contentType = $this->header('Content-Type');

        return $contentType === null ? null : strtolower(trim(explode(';', $contentType)[0]));
    }

    public function hasValidIdentity(): bool
    {
        foreach (['Via', 'From', 'To', 'Call-ID', 'CSeq'] as $name) {
            if (! $this->hasHeader($name)) {
                return false;
            }
        }

        try {
            $this->via();
            $this->from();
            $this->to();
            $this->cseq();
        } catch (InvalidArgumentException) {
            return false;
        }

        return true;
    }

    public function __toString(): string
    {
        $headers = $this->headers->without('Content-Length')->withAdded('Content-Length', (string) strlen($this->body));

        return $this->startLine()."\r\n".$headers->render()."\r\n".$this->body;
    }

    protected function required(string $name): string
    {
        return $this->header($name) ?? throw new InvalidArgumentException("Missing {$name} header");
    }
}
