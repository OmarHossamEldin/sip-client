<?php

namespace Reneknox\Sip\Behaviour;

use Reneknox\Sip\Message\Enums\Method;
use Reneknox\Sip\Message\Request;

final class PublishBehaviour extends Behaviour
{
    public function method(): Method
    {
        return Method::PUBLISH;
    }

    public function acceptsIncoming(): bool
    {
        return false;
    }

    public function request(string $event, int $expires, ?string $entityTag, string $body = '', ?string $contentType = null): Request
    {
        $account = $this->agent->account;
        $request = $this->agent->outOfDialogRequest(Method::PUBLISH, $account->addressOfRecord(), to: $account->identity())
            ->withHeader('Event', $event)
            ->withHeader('Expires', (string) $expires);

        if ($entityTag !== null) {
            $request = $request->withHeader('SIP-If-Match', $entityTag);
        }

        return $body === '' ? $request : $request->withBody($body, $contentType);
    }
}
