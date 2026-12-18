<?php

namespace Reneknox\Sip\Call\State;

use Reneknox\Sip\Call\Enums\CallStatus;

final class RingingLocally extends Offered
{
    public function status(): CallStatus
    {
        return CallStatus::RingingLocally;
    }
}
