<?php

namespace Reneknox\Sip\Behaviour;

use Reneknox\Sip\Dialog\Dialog;
use Reneknox\Sip\Message\Enums\Method;
use Reneknox\Sip\Message\Request;
use Reneknox\Sip\Message\Response;

final class PrackBehaviour extends Behaviour
{
    public function method(): Method
    {
        return Method::PRACK;
    }

    public function for(Dialog $dialog, Response $reliableProvisional): Request
    {
        $cseq = $reliableProvisional->cseq();

        return $dialog->request(Method::PRACK)
            ->withHeader('RAck', trim((string) $reliableProvisional->header('RSeq'))." {$cseq->number} {$cseq->method}");
    }

    public function handle(IncomingRequest $incoming): void
    {
        $this->rejectOutsideDialog($incoming);
    }
}
