<?php

namespace Reneknox\Sip\Behaviour;

use Reneknox\Sip\Call\Call;
use Reneknox\Sip\Dialog\Dialog;
use Reneknox\Sip\Message\Enums\Method;
use Reneknox\Sip\Message\Request;

final class ByeBehaviour extends Behaviour
{
    public function method(): Method
    {
        return Method::BYE;
    }

    public function in(Dialog $dialog): Request
    {
        return $dialog->request(Method::BYE);
    }

    public function handle(IncomingRequest $incoming): void
    {
        if (! $incoming->usage instanceof Call) {
            $this->rejectOutsideDialog($incoming);

            return;
        }

        $incoming->respond(200);
        $incoming->usage->receiveBye();
    }
}
