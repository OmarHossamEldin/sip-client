<?php

namespace Reneknox\Sip\Message;

final class Exchange
{
    public function __construct(
        public readonly Request $request,
        public readonly Response $response,
        public readonly bool $generatedLocally = false,
    ) {}

    public function succeeded(): bool
    {
        return $this->response->isSuccess();
    }
}
