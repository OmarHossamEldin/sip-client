<?php

namespace Reneknox\Sip\Behaviour;

use Reneknox\Sip\Message\Enums\Method;
use Reneknox\Sip\Message\NameAddress;
use Reneknox\Sip\Message\Request;

final class RegisterBehaviour extends Behaviour
{
    public const ALL_BINDINGS = '*';

    public function method(): Method
    {
        return Method::REGISTER;
    }

    public function acceptsIncoming(): bool
    {
        return false;
    }

    public function request(string $callId, int $sequence, NameAddress|string|null $contact, ?int $expires): Request
    {
        $account = $this->agent->account;
        $request = $this->agent->outOfDialogRequest(
            Method::REGISTER,
            $account->registrar(),
            to: $account->identity(),
            callId: $callId,
            sequence: $sequence,
        )->withoutHeader('Contact');

        if ($contact !== null) {
            $request = $request->withHeader('Contact', (string) $contact);
        }

        return $expires === null ? $request : $request->withHeader('Expires', (string) $expires);
    }
}
