<?php

namespace Reneknox\Sip\Behaviour;

use Reneknox\Sip\Call\Call;
use Reneknox\Sip\Dialog\Dialog;
use Reneknox\Sip\Message\Enums\Method;
use Reneknox\Sip\Message\Request;
use Reneknox\Sip\Message\SessionDescription;
use Reneknox\Sip\Message\Uri;

final class InviteBehaviour extends Behaviour
{
    public function method(): Method
    {
        return Method::INVITE;
    }

    public function offer(Uri $target, SessionDescription $offer): Request
    {
        return $this->agent->outOfDialogRequest(Method::INVITE, $target)
            ->withHeader('Supported', '100rel')
            ->withBody((string) $offer, SessionDescription::CONTENT_TYPE);
    }

    public function reInvite(Dialog $dialog, SessionDescription $offer): Request
    {
        return $dialog->request(Method::INVITE)
            ->withHeader('Contact', (string) $this->agent->localContact())
            ->withBody((string) $offer, SessionDescription::CONTENT_TYPE);
    }

    public function handle(IncomingRequest $incoming): void
    {
        if ($incoming->usage instanceof Call) {
            $incoming->usage->receiveReInvite($incoming);

            return;
        }

        if ($incoming->request->to()->tag() !== null) {
            $this->rejectOutsideDialog($incoming);

            return;
        }

        $events = $this->agent->events();
        if (! $events->hasIncomingCallListeners()) {
            $incoming->respond(480);

            return;
        }

        $events->incomingCall(Call::incoming($this->agent, $incoming));
    }
}
