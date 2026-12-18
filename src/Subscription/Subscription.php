<?php

namespace Reneknox\Sip\Subscription;

use Closure;
use Reneknox\Sip\Behaviour\NotifyBehaviour;
use Reneknox\Sip\Behaviour\SubscribeBehaviour;
use Reneknox\Sip\Dialog\Dialog;
use Reneknox\Sip\Dialog\DialogUsage;
use Reneknox\Sip\Message\Request;
use Reneknox\Sip\Message\Response;
use Reneknox\Sip\Message\Uri;
use Reneknox\Sip\Scheduling\RefreshTimer;
use Reneknox\Sip\Subscription\Enums\SubscriptionStatus;
use Reneknox\Sip\Transaction\ClientTransaction;
use Reneknox\Sip\UserAgent\UserAgent;
use Revolt\EventLoop;

final class Subscription implements DialogUsage
{
    private SubscriptionStatus $status = SubscriptionStatus::Subscribing;

    private ?Request $subscribe = null;

    private ?Dialog $dialog = null;

    private readonly RefreshTimer $refreshTimer;

    private ?string $terminationReason = null;

    /** @var list<Closure(self, Request): void> */
    private array $notifyListeners = [];

    public function __construct(
        private readonly UserAgent $agent,
        public readonly Uri $target,
        public readonly string $event,
        private int $expires = 3600,
        public readonly ?string $accept = null,
    ) {
        $this->refreshTimer = new RefreshTimer($this->refreshInBackground(...));
    }

    public function status(): SubscriptionStatus
    {
        return $this->status;
    }

    public function terminationReason(): ?string
    {
        return $this->terminationReason;
    }

    public function dialog(): ?Dialog
    {
        return $this->dialog;
    }

    /** @param Closure(self, Request): void $listener */
    public function onNotify(Closure $listener): self
    {
        $this->notifyListeners[] = $listener;

        return $this;
    }

    public function subscribe(): bool
    {
        $behaviour = $this->agent->behaviour(SubscribeBehaviour::class);
        $request = $behaviour->initial($this->target, $this->event, $this->expires, $this->accept);
        $this->subscribe = $request;
        $this->agent->dialogs()->awaitNotifyFor($this);

        $exchange = $this->agent->send($request, onTransaction: function (ClientTransaction $transaction): void {
            $this->subscribe = $transaction->request;
        });
        $this->subscribe = $exchange->request;

        if (! $exchange->succeeded()) {
            $this->agent->dialogs()->stopAwaitingNotifyFor($this);
            $this->terminate((string) $exchange->response->status);

            return false;
        }

        if ($this->dialog === null) {
            $this->dialog = Dialog::asCaller($exchange->request, $exchange->response);
            $this->agent->dialogs()->register($this);
        }

        $this->agent->dialogs()->stopAwaitingNotifyFor($this);
        $this->acceptGrantedExpiry($exchange->response);

        return true;
    }

    public function refresh(?int $expires = null): bool
    {
        if ($this->dialog === null || $this->status === SubscriptionStatus::Terminated) {
            return false;
        }

        $this->expires = $expires ?? $this->expires;
        $request = $this->agent->behaviour(SubscribeBehaviour::class)->refresh($this->dialog, $this->event, $this->expires, $this->accept);
        $exchange = $this->agent->send($request);

        if ($exchange->response->status === 481) {
            $this->terminate('noresource');
        } elseif ($exchange->succeeded()) {
            $this->acceptGrantedExpiry($exchange->response);
        }

        return $exchange->succeeded();
    }

    public function unsubscribe(): bool
    {
        $this->stopRefreshing();
        if ($this->dialog === null || $this->status === SubscriptionStatus::Terminated) {
            return false;
        }

        $request = $this->agent->behaviour(SubscribeBehaviour::class)->refresh($this->dialog, $this->event, 0, $this->accept);
        $succeeded = $this->agent->send($request)->succeeded();
        $this->status = SubscriptionStatus::Terminated;
        $this->terminationReason = 'unsubscribed';
        $this->forgetDialogAfter($this->agent->timers()->transactionTimeout());

        return $succeeded;
    }

    public function matchesNotify(Request $notify): bool
    {
        return $this->subscribe !== null
            && $notify->callId() === $this->subscribe->callId()
            && $notify->to()->tag() === $this->subscribe->from()->tag()
            && NotifyBehaviour::eventPackage((string) $notify->header('Event')) === NotifyBehaviour::eventPackage($this->event);
    }

    public function receiveNotify(Request $notify): void
    {
        if ($this->dialog === null && $this->subscribe !== null) {
            $this->dialog = Dialog::asCallee($notify, (string) $this->subscribe->from()->tag(), $this->subscribe->cseq()->number);
            $this->agent->dialogs()->register($this);
        } else {
            $this->dialog?->refreshTarget($notify);
        }

        $state = SubscriptionState::parse((string) $notify->header('Subscription-State'));

        foreach ($this->notifyListeners as $listener) {
            $this->agent->events()->defer(fn () => $listener($this, $notify));
        }

        if ($this->status === SubscriptionStatus::Terminated) {
            $this->agent->dialogs()->forget($this);

            return;
        }

        match ($state->value) {
            'active' => $this->status = SubscriptionStatus::Active,
            'pending' => $this->status = SubscriptionStatus::Pending,
            'terminated' => $this->terminate($state->reason ?? 'terminated'),
            default => null,
        };

        if ($state->expires !== null && $this->status !== SubscriptionStatus::Terminated) {
            $this->scheduleRefresh($state->expires);
        }
    }

    public function receiveAcknowledgement(Request $ack): void {}

    public function receiveSuccessRetransmission(Response $response): void {}

    private function acceptGrantedExpiry(Response $response): void
    {
        if ($this->status === SubscriptionStatus::Subscribing) {
            $this->status = $response->status === 202 ? SubscriptionStatus::Pending : SubscriptionStatus::Active;
        }

        $header = $response->header('Expires');
        $this->scheduleRefresh($header === null ? $this->expires : (int) $header);
    }

    private function scheduleRefresh(int $expires): void
    {
        $this->refreshTimer->scheduleIn($expires <= 0 ? 0 : max(1, $expires * 0.9));
    }

    private function stopRefreshing(): void
    {
        $this->refreshTimer->cancel();
    }

    private function forgetDialogAfter(float $seconds): void
    {
        EventLoop::unreference(EventLoop::delay($seconds, fn () => $this->agent->dialogs()->forget($this)));
    }

    private function terminate(string $reason): void
    {
        $this->stopRefreshing();
        $this->status = SubscriptionStatus::Terminated;
        $this->terminationReason = $reason;
        $this->agent->dialogs()->forget($this);
    }

    private function refreshInBackground(): void
    {
        $this->agent->events()->defer(fn () => $this->refresh());
    }
}
