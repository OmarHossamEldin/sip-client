<?php

namespace Reneknox\Sip\Transaction;

use Reneknox\Sip\Message\Via;

/**
 * Where to send the responses to a request: back over the connection it arrived on when the
 * transport is reliable, otherwise to the address in its Via (RFC 3261 18.2.2).
 */
final class ResponseRoutes
{
    /** @var array<string, array{string, int}> */
    private array $routes = [];

    public function __construct(private readonly bool $reliable) {}

    /** Remembers the connection a request arrived on, and returns the key to forget it by. */
    public function remember(Via $via, string $sourceHost, int $sourcePort): string
    {
        $key = self::key($via);
        if ($this->reliable) {
            $this->routes[$key] = [$sourceHost, $sourcePort];
        }

        return $key;
    }

    /** @return array{string, int} */
    public function for(Via $via): array
    {
        return $this->routes[self::key($via)] ?? [$via->responseHost(), $via->responsePort()];
    }

    public function forget(string $key): void
    {
        unset($this->routes[$key]);
    }

    private static function key(Via $via): string
    {
        return $via->branch().'|'.$via->sentBy();
    }
}
