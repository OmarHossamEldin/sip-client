<?php

namespace Reneknox\Sip\Call;

use Amp\Cancellation;
use Amp\DeferredFuture;
use Closure;
use LogicException;
use Reneknox\Sip\Behaviour\ByeBehaviour;
use Reneknox\Sip\Behaviour\CancelBehaviour;
use Reneknox\Sip\Behaviour\IncomingRequest;
use Reneknox\Sip\Behaviour\InfoBehaviour;
use Reneknox\Sip\Behaviour\InviteBehaviour;
use Reneknox\Sip\Behaviour\PrackBehaviour;
use Reneknox\Sip\Behaviour\ReferBehaviour;
use Reneknox\Sip\Behaviour\UpdateBehaviour;
use Reneknox\Sip\Call\Enums\CallOutcome;
use Reneknox\Sip\Call\Enums\CallStatus;
use Reneknox\Sip\Call\State\Answered;
use Reneknox\Sip\Call\State\Calling;
use Reneknox\Sip\Call\State\CallState;
use Reneknox\Sip\Call\State\Cancelling;
use Reneknox\Sip\Call\State\Ended;
use Reneknox\Sip\Call\State\HangingUp;
use Reneknox\Sip\Call\State\Offered;
use Reneknox\Sip\Call\State\RingingLocally;
use Reneknox\Sip\Dialog\Dialog;
use Reneknox\Sip\Dialog\DialogUsage;
use Reneknox\Sip\Message\Exchange;
use Reneknox\Sip\Message\NameAddress;
use Reneknox\Sip\Message\Request;
use Reneknox\Sip\Message\Response;
use Reneknox\Sip\Message\SessionDescription;
use Reneknox\Sip\Message\Uri;
use Reneknox\Sip\Transaction\ClientTransaction;
use Reneknox\Sip\Transaction\InviteClientTransaction;
use Reneknox\Sip\Transaction\InviteServerTransaction;
use Reneknox\Sip\UserAgent\UserAgent;
use Revolt\EventLoop;
use Throwable;

final class Call implements DialogUsage
{
    private CallState $state;

    private ?CallOutcome $outcome = null;

    private ?Request $invite = null;

    private ?Dialog $dialog = null;

    /** @var array<string, Dialog> */
    private array $earlyDialogs = [];

    /** @var array<string, int> */
    private array $acknowledgedSequences = [];

    private ?Request $lastAck = null;

    private ?IncomingRequest $incomingInvite = null;

    private ?string $remoteDescription = null;

    private SessionDescription $localDescription;

    private ?string $retransmissionTimer = null;

    /** @var array<string, string> */
    private array $timers = [];

    /** @var DeferredFuture<CallOutcome> */
    private DeferredFuture $ended;

    /** @var DeferredFuture<bool> */
    private DeferredFuture $answered;

    /** @var array<string, list<Closure>> */
    private array $listeners = [];

    private function __construct(
        private readonly UserAgent $agent,
        CallState $initialState,
        public readonly bool $isIncoming,
    ) {
        $this->state = $initialState;
        $this->ended = new DeferredFuture;
        $this->answered = new DeferredFuture;
        $this->localDescription = new SessionDescription(
            ip: $agent->endpoint()->host(),
            rtpPort: random_int(5000, 9999) * 2,
            username: '-',
            sessionId: random_int(1, PHP_INT_MAX >> 1),
        );
    }

    public static function dial(UserAgent $agent, Uri $target, float $ringFor): self
    {
        $call = new self($agent, new Calling, isIncoming: false);
        $call->startTimer('ring', $ringFor, fn () => $call->state->ringTimeoutElapsed($call));
        $agent->events()->defer(fn () => $call->sendInvite($target));

        return $call;
    }

    public static function incoming(UserAgent $agent, IncomingRequest $incoming): self
    {
        $call = new self($agent, new Offered, isIncoming: true);
        $call->incomingInvite = $incoming;
        $call->invite = $incoming->request;
        $call->remoteDescription = $incoming->request->body === '' ? null : $incoming->request->body;
        $call->dialog = Dialog::asCallee($incoming->request, $agent->endpoint()->newTag());
        $agent->dialogs()->register($call);

        $transaction = $incoming->transaction;
        if ($transaction instanceof InviteServerTransaction) {
            $agent->dialogs()->trackIncomingCall($transaction, $call);
        }

        return $call;
    }

    public function status(): CallStatus
    {
        return $this->state->status();
    }

    public function outcome(): ?CallOutcome
    {
        return $this->outcome;
    }

    public function callId(): ?string
    {
        return $this->invite?->callId();
    }

    public function remoteParty(): ?NameAddress
    {
        if ($this->invite === null) {
            return null;
        }

        return $this->isIncoming ? $this->invite->from()->withoutParameters() : $this->invite->to()->withoutParameters();
    }

    public function remoteDescription(): ?string
    {
        return $this->remoteDescription;
    }

    public function localDescription(): SessionDescription
    {
        return $this->localDescription;
    }

    public function dialog(): ?Dialog
    {
        return $this->dialog;
    }

    public function localTag(): string
    {
        return (string) $this->dialog?->localTag;
    }

    /** @param Closure(self): void $listener */
    public function onRinging(Closure $listener): self
    {
        return $this->listen('ringing', $listener);
    }

    /** @param Closure(self): void $listener */
    public function onAnswered(Closure $listener): self
    {
        return $this->listen('answered', $listener);
    }

    /** @param Closure(self, CallOutcome): void $listener */
    public function onEnded(Closure $listener): self
    {
        return $this->listen('ended', $listener);
    }

    /** @param Closure(self, string): void $listener */
    public function onDtmf(Closure $listener): self
    {
        return $this->listen('dtmf', $listener);
    }

    /** @param Closure(self, int): void $listener */
    public function onTransferProgress(Closure $listener): self
    {
        return $this->listen('transfer', $listener);
    }

    public function waitUntilEnded(?Cancellation $cancellation = null): CallOutcome
    {
        return $this->ended->getFuture()->await($cancellation);
    }

    public function waitForAnswer(?Cancellation $cancellation = null): bool
    {
        return $this->answered->getFuture()->await($cancellation);
    }

    public function hangUp(): void
    {
        $this->state->hangUp($this);
    }

    public function ring(): void
    {
        if ($this->state instanceof Offered && ! $this->state instanceof RingingLocally && $this->incomingInvite !== null) {
            $this->incomingInvite->respond(180, toTag: $this->localTag());
            $this->transitionTo(new RingingLocally);
        }
    }

    public function answer(): void
    {
        if (! $this->state instanceof Offered || $this->incomingInvite === null) {
            throw new LogicException("A call can only be answered while it is offered, not while it is {$this->status()->value}.");
        }

        $ok = $this->incomingInvite->respond(200, body: (string) $this->localDescription, contentType: SessionDescription::CONTENT_TYPE, toTag: $this->localTag());
        $this->retransmitUntilAcknowledged($ok);
        $this->becomeAnswered();
    }

    public function reject(int $status = 486): void
    {
        if (! $this->state instanceof Offered) {
            throw new LogicException("A call can only be rejected while it is offered, not while it is {$this->status()->value}.");
        }

        $this->rejectIncoming($status, $status === 603 ? CallOutcome::Declined : CallOutcome::Rejected);
    }

    public function sendDtmf(string $digits, int $durationMilliseconds = 160): bool
    {
        $info = $this->agent->behaviour(InfoBehaviour::class);
        foreach (str_split($digits) as $digit) {
            if (! $this->inDialog(fn (Dialog $dialog) => $info->dtmf($dialog, $digit, $durationMilliseconds))->succeeded()) {
                return false;
            }
        }

        return true;
    }

    public function transferTo(string $target): bool
    {
        $refer = $this->agent->behaviour(ReferBehaviour::class);

        return $this->inDialog(fn (Dialog $dialog) => $refer->in($dialog, $this->agent->account->target($target)))->succeeded();
    }

    public function hold(): bool
    {
        return $this->renegotiate(SessionDescription::SEND_ONLY);
    }

    public function resume(): bool
    {
        return $this->renegotiate(SessionDescription::SEND_RECEIVE);
    }

    public function update(): bool
    {
        $update = $this->agent->behaviour(UpdateBehaviour::class);

        return $this->inDialog(fn (Dialog $dialog) => $update->in($dialog))->succeeded();
    }

    public function transitionTo(CallState $state): void
    {
        if ($this->state instanceof Ended) {
            return;
        }

        $wasRinging = $this->state->status() === CallStatus::Ringing;
        $this->state = $state;

        if (! $wasRinging && $state->status() === CallStatus::Ringing) {
            $this->emit('ringing', $this);
        }
    }

    public function establish(Response $success): void
    {
        $this->acknowledge($success);
        $this->becomeAnswered();
    }

    public function acknowledgeAndHangUp(Response $success, CallOutcome $outcome = CallOutcome::Completed): void
    {
        $this->acknowledge($success);
        $this->sendBye($outcome);
    }

    public function cancel(CallOutcome $outcome): void
    {
        $invite = $this->invite;
        if ($invite === null) {
            return;
        }

        $this->transitionTo(new Cancelling($outcome));
        $this->stopTimer('ring');
        $this->agent->startTransaction($this->agent->behaviour(CancelBehaviour::class)->for($invite));
        $this->startTimer('cancel', $this->agent->timers()->transactionTimeout(), fn () => $this->end($outcome));
    }

    public function sendBye(CallOutcome $outcome): void
    {
        $this->transitionTo(new HangingUp($outcome));
        $this->stopTimer('ring');
        $this->stopRetransmitting();

        $dialog = $this->dialog;
        if ($dialog === null) {
            $this->end($outcome);

            return;
        }

        $this->agent->events()->defer(function () use ($dialog, $outcome): void {
            try {
                $this->agent->send($this->agent->behaviour(ByeBehaviour::class)->in($dialog));
            } finally {
                $this->end($outcome);
            }
        });
    }

    public function rejectIncoming(int $status, CallOutcome $outcome): void
    {
        $this->incomingInvite?->respond($status, toTag: $this->localTag());
        $this->end($outcome);
    }

    public function end(CallOutcome $outcome): void
    {
        if ($this->state instanceof Ended) {
            return;
        }

        $this->state = new Ended;
        $this->outcome = $outcome;
        foreach (array_keys($this->timers) as $name) {
            $this->stopTimer($name);
        }
        $this->stopRetransmitting();

        $this->agent->dialogs()->forget($this);
        $this->answered->isComplete() || $this->answered->complete(false);
        $this->ended->complete($outcome);
        $this->emit('ended', $this, $outcome);
    }

    public function receiveCancel(): void
    {
        $this->state->remoteCancelled($this);
    }

    public function receiveBye(): void
    {
        $this->state->remoteHungUp($this);
    }

    public function receiveReInvite(IncomingRequest $incoming): void
    {
        $this->dialog?->refreshTarget($incoming->request);
        if ($incoming->request->body !== '') {
            $this->remoteDescription = $incoming->request->body;
        }

        $ok = $incoming->respond(200, body: (string) $this->localDescription, contentType: SessionDescription::CONTENT_TYPE, toTag: $this->localTag());
        $this->retransmitUntilAcknowledged($ok);
    }

    public function receiveUpdate(IncomingRequest $incoming): void
    {
        $this->dialog?->refreshTarget($incoming->request);
        if ($incoming->request->body === '') {
            $incoming->respond(200, toTag: $this->localTag());

            return;
        }

        $this->remoteDescription = $incoming->request->body;
        $incoming->respond(200, body: (string) $this->localDescription, contentType: SessionDescription::CONTENT_TYPE, toTag: $this->localTag());
    }

    public function receiveInfo(Request $info): void
    {
        $digit = InfoBehaviour::digitIn($info);
        if ($digit !== null) {
            $this->emit('dtmf', $this, $digit);
        }
    }

    public function receiveTransferProgress(Request $notify): void
    {
        $status = ReferBehaviour::transferStatus($notify->body);
        if ($status !== null) {
            $this->emit('transfer', $this, $status);
        }
    }

    public function receiveAcknowledgement(Request $ack): void
    {
        $this->stopRetransmitting();
        $this->dialog?->confirm();
    }

    public function receiveSuccessRetransmission(Response $response): void
    {
        $sequence = $response->cseq()->number;
        if ($this->lastAck !== null && $this->lastAck->cseq()->number === $sequence) {
            $this->agent->resend($this->lastAck);
        }
    }

    private function sendInvite(Uri $target): void
    {
        $offer = $this->agent->behaviour(InviteBehaviour::class)->offer($target, $this->localDescription);

        try {
            $exchange = $this->agent->send(
                $offer,
                onProvisional: $this->receiveProvisional(...),
                onTransaction: $this->watchInviteTransaction(...),
            );
        } catch (Throwable $error) {
            $this->agent->events()->reportError($error);
            $this->end(CallOutcome::Unreachable);

            return;
        }

        if ($exchange->generatedLocally) {
            $this->state->transactionFailed($this);

            return;
        }

        $this->state->finalReceived($this, $exchange->response);
    }

    private function watchInviteTransaction(ClientTransaction $transaction): void
    {
        $this->invite = $transaction->request;
        $this->earlyDialogs = [];

        if ($transaction instanceof InviteClientTransaction) {
            $transaction->onSuccessRetransmission($this->receiveSuccessRetransmission(...));
        }
    }

    private function receiveProvisional(Response $response): void
    {
        if ($this->invite !== null && $response->createsDialog()) {
            $tag = (string) $response->toTag();
            $this->earlyDialogs[$tag] ??= Dialog::asCaller($this->invite, $response);

            if ($response->isReliableProvisional()) {
                $this->acknowledgeReliably($this->earlyDialogs[$tag], $response);
            }
        }

        $this->state->provisionalReceived($this, $response);
    }

    private function acknowledgeReliably(Dialog $dialog, Response $response): void
    {
        $sequence = (int) trim((string) $response->header('RSeq'));
        $tag = (string) $response->toTag();
        if ($sequence <= ($this->acknowledgedSequences[$tag] ?? 0)) {
            return;
        }

        $this->acknowledgedSequences[$tag] = $sequence;
        $prack = $this->agent->behaviour(PrackBehaviour::class)->for($dialog, $response);
        $this->agent->events()->defer(fn () => $this->agent->send($prack));
    }

    private function acknowledge(Response $success): void
    {
        $invite = $this->invite;
        if ($invite === null) {
            return;
        }

        $tag = (string) $success->toTag();
        $dialog = $this->earlyDialogs[$tag] ?? Dialog::asCaller($invite, $success);
        $dialog->confirm($success);
        $this->dialog = $dialog;
        $this->agent->dialogs()->register($this);

        if ($success->body !== '') {
            $this->remoteDescription = $success->body;
        }

        $this->lastAck = $this->agent->sendAck($this->agent->ack()->forSuccess($dialog, $invite));
    }

    private function becomeAnswered(): void
    {
        $this->stopTimer('ring');
        $this->transitionTo(new Answered);
        $this->answered->isComplete() || $this->answered->complete(true);
        $this->emit('answered', $this);
    }

    private function renegotiate(string $direction): bool
    {
        if (! $this->status()->isEstablished()) {
            return false;
        }

        $this->localDescription = $this->localDescription->nextVersion($direction);
        $invite = $this->agent->behaviour(InviteBehaviour::class);
        $exchange = $this->inDialog(fn (Dialog $dialog) => $invite->reInvite($dialog, $this->localDescription));

        if ($exchange->succeeded() && $this->dialog !== null) {
            $this->dialog->refreshTarget($exchange->response);
            if ($exchange->response->body !== '') {
                $this->remoteDescription = $exchange->response->body;
            }
            $this->lastAck = $this->agent->sendAck($this->agent->ack()->forSuccess($this->dialog, $exchange->request));
        }

        return $exchange->succeeded();
    }

    /** @param Closure(Dialog): Request $build */
    private function inDialog(Closure $build): Exchange
    {
        if ($this->dialog === null || ! $this->status()->isEstablished()) {
            throw new LogicException("This needs an answered call, but the call is {$this->status()->value}.");
        }

        return $this->agent->send($build($this->dialog));
    }

    private function retransmitUntilAcknowledged(Response $success): void
    {
        $this->stopRetransmitting();
        $timers = $this->agent->timers();
        $deadline = microtime(true) + $timers->transactionTimeout();

        $schedule = function (float $interval) use (&$schedule, $success, $timers, $deadline): void {
            $this->retransmissionTimer = EventLoop::delay($interval, function () use (&$schedule, $interval, $success, $timers, $deadline): void {
                $this->retransmissionTimer = null;
                if (microtime(true) >= $deadline) {
                    if ($this->status()->isEstablished()) {
                        $this->sendBye(CallOutcome::Completed);
                    }

                    return;
                }

                $this->agent->sendResponse($success);
                $schedule($timers->nextRetransmitInterval($interval));
            });
        };

        $schedule($timers->t1);
    }

    private function stopRetransmitting(): void
    {
        if ($this->retransmissionTimer !== null) {
            EventLoop::cancel($this->retransmissionTimer);
            $this->retransmissionTimer = null;
        }
    }

    private function startTimer(string $name, float $seconds, Closure $callback): void
    {
        $this->stopTimer($name);
        $this->timers[$name] = EventLoop::delay($seconds, function () use ($name, $callback): void {
            unset($this->timers[$name]);
            $callback();
        });
    }

    private function stopTimer(string $name): void
    {
        if (isset($this->timers[$name])) {
            EventLoop::cancel($this->timers[$name]);
            unset($this->timers[$name]);
        }
    }

    private function listen(string $event, Closure $listener): self
    {
        $this->listeners[$event][] = $listener;

        return $this;
    }

    private function emit(string $event, mixed ...$arguments): void
    {
        foreach ($this->listeners[$event] ?? [] as $listener) {
            $this->agent->events()->defer(fn () => $listener(...$arguments));
        }
    }
}
