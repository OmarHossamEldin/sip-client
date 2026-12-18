<?php

namespace Reneknox\Sip\Transaction;

use Reneknox\Sip\Message\Request;
use Reneknox\Sip\Message\Response;
use Reneknox\Sip\Transaction\Enums\TransactionState;

final class NonInviteServerTransaction extends ServerTransaction
{
    protected function initialState(): TransactionState
    {
        return TransactionState::Trying;
    }

    public function respond(Response $response): void
    {
        if ($this->state !== TransactionState::Trying && $this->state !== TransactionState::Proceeding) {
            return;
        }

        $this->sendResponse($response);

        if ($response->isProvisional()) {
            $this->state = TransactionState::Proceeding;

            return;
        }

        $this->state = TransactionState::Completed;
        $this->startTimer('J', $this->waitUnlessReliable($this->timers->transactionTimeout()), $this->terminate(...));
    }

    public function receiveRetransmission(Request $request): void
    {
        if ($this->lastResponse !== null && $this->state !== TransactionState::Trying) {
            $this->transmit((string) $this->lastResponse);
        }
    }
}
