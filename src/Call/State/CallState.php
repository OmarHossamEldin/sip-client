<?php

namespace Reneknox\Sip\Call\State;

use Reneknox\Sip\Call\Call;
use Reneknox\Sip\Call\Enums\CallOutcome;
use Reneknox\Sip\Call\Enums\CallStatus;
use Reneknox\Sip\Message\Response;

abstract class CallState
{
    abstract public function status(): CallStatus;

    public function provisionalReceived(Call $call, Response $response): void {}

    public function finalReceived(Call $call, Response $response): void
    {
        if ($response->isSuccess()) {
            $call->acknowledgeAndHangUp($response);
        }
    }

    public function transactionFailed(Call $call): void
    {
        $call->end(CallOutcome::Unreachable);
    }

    public function ringTimeoutElapsed(Call $call): void {}

    public function hangUp(Call $call): void {}

    public function remoteHungUp(Call $call): void {}

    public function remoteCancelled(Call $call): void {}
}
