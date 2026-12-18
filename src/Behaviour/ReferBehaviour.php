<?php

namespace Reneknox\Sip\Behaviour;

use Reneknox\Sip\Dialog\Dialog;
use Reneknox\Sip\Message\Enums\Method;
use Reneknox\Sip\Message\Request;
use Reneknox\Sip\Message\Uri;

final class ReferBehaviour extends Behaviour
{
    public function method(): Method
    {
        return Method::REFER;
    }

    public function acceptsIncoming(): bool
    {
        return false;
    }

    public function in(Dialog $dialog, Uri $referTo): Request
    {
        return $dialog->request(Method::REFER)
            ->withHeader('Refer-To', "<{$referTo}>")
            ->withHeader('Referred-By', (string) $this->agent->account->identity())
            ->withHeader('Contact', (string) $this->agent->localContact());
    }

    public static function transferStatus(string $sipFragment): ?int
    {
        return preg_match('/^SIP\/2\.0\s+(\d{3})/', trim($sipFragment), $matches) ? (int) $matches[1] : null;
    }
}
