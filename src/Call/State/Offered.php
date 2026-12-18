<?php

namespace Reneknox\Sip\Call\State;

use Reneknox\Sip\Call\Call;
use Reneknox\Sip\Call\Enums\CallOutcome;
use Reneknox\Sip\Call\Enums\CallStatus;

class Offered extends CallState
{
    public function status(): CallStatus
    {
        return CallStatus::Offered;
    }

    public function hangUp(Call $call): void
    {
        $call->rejectIncoming(603, CallOutcome::Declined);
    }

    public function remoteCancelled(Call $call): void
    {
        $call->rejectIncoming(487, CallOutcome::Cancelled);
    }
}
