<?php

namespace Reneknox\Sip\Messaging;

use Reneknox\Sip\Message\NameAddress;
use Reneknox\Sip\Message\Request;

final class IncomingMessage
{
    public function __construct(
        public readonly NameAddress $from,
        public readonly string $body,
        public readonly ?string $contentType,
        public readonly Request $request,
    ) {}

    public static function from(Request $request): self
    {
        return new self($request->from()->withoutParameters(), $request->body, $request->contentType(), $request);
    }

    public function sender(): string
    {
        return (string) ($this->from->uri->user ?? $this->from->uri->host);
    }
}
