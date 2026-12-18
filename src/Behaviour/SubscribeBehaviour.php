<?php

namespace Reneknox\Sip\Behaviour;

use Reneknox\Sip\Dialog\Dialog;
use Reneknox\Sip\Message\Enums\Method;
use Reneknox\Sip\Message\Request;
use Reneknox\Sip\Message\Uri;

final class SubscribeBehaviour extends Behaviour
{
    public function method(): Method
    {
        return Method::SUBSCRIBE;
    }

    public function acceptsIncoming(): bool
    {
        return false;
    }

    public function initial(Uri $target, string $event, int $expires, ?string $accept): Request
    {
        $request = $this->agent->outOfDialogRequest(Method::SUBSCRIBE, $target)
            ->withHeader('Event', $event)
            ->withHeader('Expires', (string) $expires);

        return $accept === null ? $request : $request->withHeader('Accept', $accept);
    }

    public function refresh(Dialog $dialog, string $event, int $expires, ?string $accept): Request
    {
        $request = $dialog->request(Method::SUBSCRIBE)
            ->withHeader('Event', $event)
            ->withHeader('Expires', (string) $expires)
            ->withHeader('Contact', (string) $this->agent->localContact());

        return $accept === null ? $request : $request->withHeader('Accept', $accept);
    }
}
