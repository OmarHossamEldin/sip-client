<?php

namespace Reneknox\Sip\Testing;

use Reneknox\Sip\Message\Parser;
use Reneknox\Sip\Message\Response;

final class RawExchange
{
    /** @param list<string> $received */
    public function __construct(
        public readonly string $sent,
        public readonly array $received,
    ) {}

    /** @return list<Response> */
    public function responses(): array
    {
        $responses = [];
        foreach ($this->received as $data) {
            $message = Parser::parse($data);
            if ($message instanceof Response) {
                $responses[] = $message;
            }
        }

        return $responses;
    }

    public function finalResponse(): ?Response
    {
        foreach ($this->responses() as $response) {
            if ($response->status >= 200) {
                return $response;
            }
        }

        return null;
    }

    public function status(): ?int
    {
        $responses = $this->responses();

        return $this->finalResponse()->status ?? ($responses === [] ? null : $responses[count($responses) - 1]->status);
    }

    public function gotReply(): bool
    {
        return $this->received !== [];
    }
}
