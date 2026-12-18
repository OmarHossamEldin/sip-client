<?php

namespace Reneknox\Sip\Call\State;

use Reneknox\Sip\Call\Call;
use Reneknox\Sip\Call\Enums\CallOutcome;
use Reneknox\Sip\Call\Enums\CallStatus;
use Reneknox\Sip\Message\Response;

class Calling extends CallState
{
    public function status(): CallStatus
    {
        return CallStatus::Calling;
    }

    public function provisionalReceived(Call $call, Response $response): void
    {
        $call->transitionTo($response->status === 180 || $response->status === 183 ? new Ringing : new Proceeding);
    }

    public function finalReceived(Call $call, Response $response): void
    {
        if ($response->isSuccess()) {
            $call->establish($response);

            return;
        }

        $call->end(CallOutcome::fromFailure($response));
    }

    public function ringTimeoutElapsed(Call $call): void
    {
        $call->transitionTo(new WaitingToCancel(CallOutcome::NoAnswer));
    }

    public function hangUp(Call $call): void
    {
        $call->transitionTo(new WaitingToCancel(CallOutcome::Cancelled));
    }
}
