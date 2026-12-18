<?php

namespace Reneknox\Sip\Call\State;

use Reneknox\Sip\Call\Call;
use Reneknox\Sip\Call\Enums\CallStatus;
use Reneknox\Sip\Message\Response;

final class Ringing extends Proceeding
{
    public function status(): CallStatus
    {
        return CallStatus::Ringing;
    }

    public function provisionalReceived(Call $call, Response $response): void {}
}
