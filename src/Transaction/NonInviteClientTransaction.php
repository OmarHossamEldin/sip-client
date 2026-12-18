<?php

namespace Reneknox\Sip\Transaction;

use Reneknox\Sip\Message\Response;
use Reneknox\Sip\Transaction\Enums\TransactionState;

final class NonInviteClientTransaction extends ClientTransaction
{
    protected function initialState(): TransactionState
    {
        return TransactionState::Trying;
    }

    public function start(): void
    {
        $this->transmit((string) $this->request);
        if (! $this->reliable) {
            $this->scheduleRetransmit($this->timers->t1);
        }
        $this->startTimer('F', $this->timers->transactionTimeout(), $this->timedOut(...));
    }

    public function receive(Response $response): void
    {
        if ($this->state !== TransactionState::Trying && $this->state !== TransactionState::Proceeding) {
            return;
        }

        if ($response->isProvisional()) {
            $this->state = TransactionState::Proceeding;
            $this->deliverProvisional($response);

            return;
        }

        $this->state = TransactionState::Completed;
        $this->stopTimer('E');
        $this->stopTimer('F');
        $this->deliverFinal($response);
        $this->startTimer('K', $this->waitUnlessReliable($this->timers->t4), $this->terminate(...));
    }

    private function scheduleRetransmit(float $interval): void
    {
        $this->startTimer('E', $interval, function () use ($interval): void {
            $this->transmit((string) $this->request);
            $this->scheduleRetransmit(
                $this->state === TransactionState::Proceeding ? $this->timers->t2 : $this->timers->nextRetransmitInterval($interval),
            );
        });
    }
}
