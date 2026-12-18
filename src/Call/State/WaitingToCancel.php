<?php

namespace Reneknox\Sip\Call\State;

use Reneknox\Sip\Call\Call;
use Reneknox\Sip\Call\Enums\CallOutcome;
use Reneknox\Sip\Call\Enums\CallStatus;
use Reneknox\Sip\Message\Response;

final class WaitingToCancel extends CallState
{
    public function __construct(private readonly CallOutcome $outcome) {}

    public function status(): CallStatus
    {
        return CallStatus::WaitingToCancel;
    }

    public function provisionalReceived(Call $call, Response $response): void
    {
        $call->cancel($this->outcome);
    }

    public function transactionFailed(Call $call): void
    {
        $call->end($this->outcome);
    }

    public function finalReceived(Call $call, Response $response): void
    {
        if ($response->isSuccess()) {
            $call->acknowledgeAndHangUp($response, $this->outcome);

            return;
        }

        $call->end($this->outcome);
    }
}
