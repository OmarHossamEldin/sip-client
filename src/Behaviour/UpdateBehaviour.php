<?php

namespace Reneknox\Sip\Behaviour;

use Reneknox\Sip\Call\Call;
use Reneknox\Sip\Dialog\Dialog;
use Reneknox\Sip\Message\Request;
use Reneknox\Sip\Message\SessionDescription;
use Reneknox\Sip\Method;

final class UpdateBehaviour extends Behaviour
{
    public function method(): Method
    {
        return Method::UPDATE;
    }

    public function in(Dialog $dialog, ?SessionDescription $offer = null): Request
    {
        $request = $dialog->request(Method::UPDATE)->withHeader('Contact', (string) $this->agent->localContact());

        return $offer === null ? $request : $request->withBody((string) $offer, SessionDescription::CONTENT_TYPE);
    }

    public function handle(IncomingRequest $incoming): void
    {
        if (! $incoming->usage instanceof Call) {
            $this->rejectOutsideDialog($incoming);

            return;
        }

        $incoming->usage->receiveUpdate($incoming);
    }
}
