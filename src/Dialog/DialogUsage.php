<?php

namespace Reneknox\Sip\Dialog;

use Reneknox\Sip\Message\Request;
use Reneknox\Sip\Message\Response;

interface DialogUsage
{
    public function dialog(): ?Dialog;

    public function receiveAcknowledgement(Request $ack): void;

    public function receiveSuccessRetransmission(Response $response): void;
}
