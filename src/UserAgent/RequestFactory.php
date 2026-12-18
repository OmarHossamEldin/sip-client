<?php

namespace Reneknox\Sip\UserAgent;

use Reneknox\Sip\Account\Account;
use Reneknox\Sip\Message\Enums\Method;
use Reneknox\Sip\Message\NameAddress;
use Reneknox\Sip\Message\Request;
use Reneknox\Sip\Message\Uri;

/**
 * Builds requests that start outside any dialog, from the account's identity.
 */
final class RequestFactory
{
    public function __construct(
        private readonly Account $account,
        private readonly LocalEndpoint $endpoint,
    ) {}

    public function outOfDialog(Method $method, Uri $target, ?NameAddress $to = null, ?string $callId = null, int $sequence = 1): Request
    {
        $request = Request::create($method, $target)
            ->withHeader('From', (string) $this->account->identity()->withTag($this->endpoint->newTag()))
            ->withHeader('To', (string) ($to ?? new NameAddress($target)))
            ->withHeader('Call-ID', $callId ?? $this->endpoint->newCallId())
            ->withHeader('CSeq', "{$sequence} {$method->value}");

        return $method->carriesContact() ? $request->withHeader('Contact', (string) $this->endpoint->contact()) : $request;
    }
}
