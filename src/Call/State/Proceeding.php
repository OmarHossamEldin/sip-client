<?php

namespace Reneknox\Sip\Call\State;

use Reneknox\Sip\Call\Call;
use Reneknox\Sip\Call\Enums\CallOutcome;
use Reneknox\Sip\Call\Enums\CallStatus;
use Reneknox\Sip\Message\Response;

class Proceeding extends Calling
{
    public function status(): CallStatus
    {
        return CallStatus::Proceeding;
    }

    public function provisionalReceived(Call $call, Response $response): void
    {
        if ($response->status === 180 || $response->status === 183) {
            $call->transitionTo(new Ringing);
        }
    }

    public function ringTimeoutElapsed(Call $call): void
    {
        $call->cancel(CallOutcome::NoAnswer);
    }

    public function hangUp(Call $call): void
    {
        $call->cancel(CallOutcome::Cancelled);
    }
}
