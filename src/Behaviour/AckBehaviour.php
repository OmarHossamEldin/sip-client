<?php

namespace Reneknox\Sip\Behaviour;

use Reneknox\Sip\Dialog\Dialog;
use Reneknox\Sip\Dialog\DialogUsage;
use Reneknox\Sip\Message\Enums\Method;
use Reneknox\Sip\Message\Request;

final class AckBehaviour
{
    public function forSuccess(Dialog $dialog, Request $invite): Request
    {
        $ack = $dialog->request(Method::ACK, $invite->cseq()->number);

        foreach (['Authorization', 'Proxy-Authorization'] as $name) {
            $values = $invite->headerValues($name);
            if ($values !== []) {
                $ack = $ack->withHeaderValues($name, $values);
            }
        }

        return $ack;
    }

    public function receive(Request $ack, ?DialogUsage $usage): void
    {
        $usage?->receiveAcknowledgement($ack);
    }
}
