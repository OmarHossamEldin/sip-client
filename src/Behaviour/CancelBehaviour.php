<?php

namespace Reneknox\Sip\Behaviour;

use Reneknox\Sip\Message\Enums\Method;
use Reneknox\Sip\Message\Headers;
use Reneknox\Sip\Message\Request;

final class CancelBehaviour extends Behaviour
{
    public function method(): Method
    {
        return Method::CANCEL;
    }

    public function for(Request $invite): Request
    {
        $headers = Headers::from([
            'Via' => (string) $invite->via(),
            'Max-Forwards' => $invite->header('Max-Forwards') ?? '70',
            'From' => (string) $invite->header('From'),
            'To' => (string) $invite->header('To'),
            'Call-ID' => $invite->callId(),
            'CSeq' => "{$invite->cseq()->number} CANCEL",
        ]);

        $routes = $invite->headerValues('Route');
        if ($routes !== []) {
            $headers = $headers->with('Route', $routes);
        }

        return new Request(Method::CANCEL->value, $invite->uri, $headers);
    }

    public function handle(IncomingRequest $incoming): void
    {
        $invite = $this->agent->transactions()->findInviteServerTransaction($incoming->request);
        $call = $invite === null ? null : $this->agent->dialogs()->incomingCallFor($invite);

        if ($invite === null || $call === null) {
            $this->rejectOutsideDialog($incoming);

            return;
        }

        $incoming->respond(200, toTag: $incoming->request->to()->tag() ?? $call->localTag());
        $call->receiveCancel();
    }
}
