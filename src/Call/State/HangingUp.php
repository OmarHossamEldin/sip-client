<?php

namespace Reneknox\Sip\Call\State;

use Reneknox\Sip\Call\Call;
use Reneknox\Sip\Call\Enums\CallOutcome;
use Reneknox\Sip\Call\Enums\CallStatus;

final class HangingUp extends CallState
{
    public function __construct(public readonly CallOutcome $outcome) {}

    public function status(): CallStatus
    {
        return CallStatus::HangingUp;
    }

    public function remoteHungUp(Call $call): void
    {
        $call->end($this->outcome);
    }
}
