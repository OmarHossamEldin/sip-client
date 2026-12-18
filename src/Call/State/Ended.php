<?php

namespace Reneknox\Sip\Call\State;

use Reneknox\Sip\Call\Call;
use Reneknox\Sip\Call\Enums\CallStatus;
use Reneknox\Sip\Message\Response;

final class Ended extends CallState
{
    public function status(): CallStatus
    {
        return CallStatus::Ended;
    }

    public function finalReceived(Call $call, Response $response): void {}
}
