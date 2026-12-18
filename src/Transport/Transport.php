<?php

namespace Reneknox\Sip\Transport;

use Closure;
use Reneknox\Sip\Transport\Enums\Protocol;

interface Transport
{
    public function protocol(): Protocol;

    public function send(string $host, int $port, string $data): void;

    /** @param Closure(string $data, string $host, int $port): void $receiver */
    public function onReceive(Closure $receiver): void;

    public function localHost(): string;

    public function localPort(): int;

    public function close(): void;
}
