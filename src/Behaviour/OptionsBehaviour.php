<?php

namespace Reneknox\Sip\Behaviour;

use Reneknox\Sip\Message\Enums\Method;
use Reneknox\Sip\Message\Request;
use Reneknox\Sip\Message\SessionDescription;
use Reneknox\Sip\Message\Uri;

final class OptionsBehaviour extends Behaviour
{
    public function method(): Method
    {
        return Method::OPTIONS;
    }

    public function request(Uri $target): Request
    {
        return $this->agent->outOfDialogRequest(Method::OPTIONS, $target)
            ->withHeader('Accept', SessionDescription::CONTENT_TYPE);
    }

    public function handle(IncomingRequest $incoming): void
    {
        $incoming->respond(200, [
            'Allow' => $this->agent->allowedMethods(),
            'Accept' => SessionDescription::CONTENT_TYPE,
            'Supported' => '100rel',
        ]);
    }
}
