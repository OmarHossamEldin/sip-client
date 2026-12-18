<?php

namespace Reneknox\Sip\Transaction;

use Closure;
use Reneknox\Sip\Message\Headers;
use Reneknox\Sip\Message\Request;
use Reneknox\Sip\Message\Response;
use Reneknox\Sip\Transaction\Enums\TransactionState;

final class InviteClientTransaction extends ClientTransaction
{
    private ?Request $ack = null;

    /** @var list<Closure(Response): void> */
    private array $successRetransmissionListeners = [];

    protected function initialState(): TransactionState
    {
        return TransactionState::Calling;
    }

    public function start(): void
    {
        $this->transmit((string) $this->request);
        if (! $this->reliable) {
            $this->scheduleRetransmit($this->timers->t1);
        }
        $this->startTimer('B', $this->timers->transactionTimeout(), $this->timedOut(...));
    }

    /** @param Closure(Response): void $listener */
    public function onSuccessRetransmission(Closure $listener): void
    {
        $this->successRetransmissionListeners[] = $listener;
    }

    public function receive(Response $response): void
    {
        match (true) {
            $this->isAwaitingFinal() && $response->isProvisional() => $this->proceed($response),
            $this->isAwaitingFinal() && $response->isSuccess() => $this->accept($response),
            $this->isAwaitingFinal() => $this->complete($response),
            $this->state === TransactionState::Accepted && $response->isSuccess() => $this->notifySuccessRetransmission($response),
            $this->state === TransactionState::Completed && ! $response->isSuccess() && $this->ack !== null => $this->transmit((string) $this->ack),
            default => null,
        };
    }

    public static function acknowledgementFor(Request $invite, Response $response): Request
    {
        $headers = Headers::from([
            'Via' => (string) $invite->via(),
            'Max-Forwards' => $invite->header('Max-Forwards') ?? '70',
            'From' => (string) $invite->header('From'),
            'To' => (string) $response->header('To'),
            'Call-ID' => $invite->callId(),
            'CSeq' => "{$invite->cseq()->number} ACK",
        ]);

        foreach (['Route', 'Authorization', 'Proxy-Authorization'] as $name) {
            $values = $invite->headerValues($name);
            if ($values !== []) {
                $headers = $headers->with($name, $values);
            }
        }

        return new Request('ACK', $invite->uri, $headers);
    }

    private function isAwaitingFinal(): bool
    {
        return $this->state === TransactionState::Calling || $this->state === TransactionState::Proceeding;
    }

    private function scheduleRetransmit(float $interval): void
    {
        $this->startTimer('A', $interval, function () use ($interval): void {
            if ($this->state === TransactionState::Calling) {
                $this->transmit((string) $this->request);
                $this->scheduleRetransmit($interval * 2);
            }
        });
    }

    private function proceed(Response $response): void
    {
        $this->state = TransactionState::Proceeding;
        $this->stopTimer('A');
        $this->stopTimer('B');
        $this->deliverProvisional($response);
    }

    private function accept(Response $response): void
    {
        $this->state = TransactionState::Accepted;
        $this->stopTimer('A');
        $this->stopTimer('B');
        $this->deliverFinal($response);
        $this->startTimer('M', $this->timers->transactionTimeout(), $this->terminate(...));
    }

    private function complete(Response $response): void
    {
        $this->state = TransactionState::Completed;
        $this->stopTimer('A');
        $this->stopTimer('B');
        $this->ack = self::acknowledgementFor($this->request, $response);
        $this->transmit((string) $this->ack);
        $this->deliverFinal($response);
        $this->startTimer('D', $this->waitUnlessReliable($this->timers->d), $this->terminate(...));
    }

    private function notifySuccessRetransmission(Response $response): void
    {
        foreach ($this->successRetransmissionListeners as $listener) {
            $listener($response);
        }
    }
}
