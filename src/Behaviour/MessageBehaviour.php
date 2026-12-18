<?php

namespace Reneknox\Sip\Behaviour;

use Reneknox\Sip\Message\Enums\Method;
use Reneknox\Sip\Message\Request;
use Reneknox\Sip\Message\Uri;
use Reneknox\Sip\Messaging\IncomingMessage;

final class MessageBehaviour extends Behaviour
{
    public function method(): Method
    {
        return Method::MESSAGE;
    }

    public function request(Uri $target, string $body, string $contentType = 'text/plain'): Request
    {
        return $this->agent->outOfDialogRequest(Method::MESSAGE, $target)->withBody($body, $contentType);
    }

    public function handle(IncomingRequest $incoming): void
    {
        $incoming->respond(200);
        $this->agent->events()->message(IncomingMessage::from($incoming->request));
    }
}
