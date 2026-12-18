<?php

namespace Reneknox\Sip\Call\State;

use Reneknox\Sip\Call\Call;
use Reneknox\Sip\Call\Enums\CallOutcome;
use Reneknox\Sip\Call\Enums\CallStatus;
use Reneknox\Sip\Message\Response;

final class Answered extends CallState
{
    public function status(): CallStatus
    {
        return CallStatus::Answered;
    }

    public function finalReceived(Call $call, Response $response): void {}

    public function hangUp(Call $call): void
    {
        $call->sendBye(CallOutcome::Completed);
    }

    public function remoteHungUp(Call $call): void
    {
        $call->end(CallOutcome::Completed);
    }
}
