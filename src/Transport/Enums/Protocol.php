<?php

namespace Reneknox\Sip\Transport\Enums;

enum Protocol: string
{
    case Udp = 'UDP';
    case Tcp = 'TCP';
    case Tls = 'TLS';

    public function isReliable(): bool
    {
        return $this !== self::Udp;
    }

    public function defaultPort(): int
    {
        return $this === self::Tls ? 5061 : 5060;
    }

    public function uriParameter(): ?string
    {
        return $this === self::Udp ? null : strtolower($this->value);
    }
}
