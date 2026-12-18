<?php

namespace Reneknox\Sip\Transaction;

use Closure;
use Reneknox\Sip\Message\Request;
use Reneknox\Sip\Message\Response;
use Reneknox\Sip\Transaction\Enums\TransactionState;

final class InviteServerTransaction extends ServerTransaction
{
    /** @var list<Closure(): void> */
    private array $acknowledgementTimeoutListeners = [];

    protected function initialState(): TransactionState
    {
        return TransactionState::Proceeding;
    }

    /** @param Closure(): void $listener */
    public function onAcknowledgementTimeout(Closure $listener): void
    {
        $this->acknowledgementTimeoutListeners[] = $listener;
    }

    public function respond(Response $response): void
    {
        if ($this->state !== TransactionState::Proceeding) {
            return;
        }

        $this->sendResponse($response);

        if ($response->isSuccess()) {
            $this->state = TransactionState::Accepted;
            $this->startTimer('L', $this->timers->transactionTimeout(), $this->terminate(...));
        } elseif ($response->isFinal()) {
            $this->state = TransactionState::Completed;
            if (! $this->reliable) {
                $this->scheduleRetransmit($this->timers->t1);
            }
            $this->startTimer('H', $this->timers->transactionTimeout(), function (): void {
                foreach ($this->acknowledgementTimeoutListeners as $listener) {
                    $listener();
                }
                $this->terminate();
            });
        }
    }

    public function receiveRetransmission(Request $request): void
    {
        if ($request->method === 'ACK') {
            $this->acknowledge();

            return;
        }

        if (($this->state === TransactionState::Proceeding || $this->state === TransactionState::Completed) && $this->lastResponse !== null) {
            $this->transmit((string) $this->lastResponse);
        }
    }

    private function acknowledge(): void
    {
        if ($this->state !== TransactionState::Completed) {
            return;
        }

        $this->state = TransactionState::Confirmed;
        $this->stopTimer('G');
        $this->stopTimer('H');
        $this->startTimer('I', $this->waitUnlessReliable($this->timers->t4), $this->terminate(...));
    }

    private function scheduleRetransmit(float $interval): void
    {
        $this->startTimer('G', $interval, function () use ($interval): void {
            if ($this->state === TransactionState::Completed && $this->lastResponse !== null) {
                $this->transmit((string) $this->lastResponse);
                $this->scheduleRetransmit($this->timers->nextRetransmitInterval($interval));
            }
        });
    }
}
