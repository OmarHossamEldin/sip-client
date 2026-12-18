<?php

namespace Reneknox\Sip\UserAgent;

use Reneknox\Sip\Call\Call;
use Reneknox\Sip\Dialog\Dialog;
use Reneknox\Sip\Dialog\DialogUsage;
use Reneknox\Sip\Message\Request;
use Reneknox\Sip\Message\Response;
use Reneknox\Sip\Subscription\Subscription;
use Reneknox\Sip\Transaction\InviteServerTransaction;

/**
 * Finds the call or subscription an incoming message belongs to.
 */
final class DialogRegistry
{
    /** @var array<string, DialogUsage> */
    private array $dialogs = [];

    /** @var array<string, Call> */
    private array $incomingCalls = [];

    /** @var array<int, Subscription> */
    private array $pendingSubscriptions = [];

    public function register(DialogUsage $usage): void
    {
        $dialog = $usage->dialog();
        if ($dialog !== null) {
            $this->dialogs[$dialog->id()] = $usage;
        }
    }

    public function forget(DialogUsage $usage): void
    {
        $dialog = $usage->dialog();
        if ($dialog !== null) {
            unset($this->dialogs[$dialog->id()]);
        }
    }

    public function forIncomingRequest(Request $request): ?DialogUsage
    {
        return $this->dialogs[Dialog::idOfIncomingRequest($request)] ?? null;
    }

    public function forResponse(Response $response): ?DialogUsage
    {
        return $this->dialogs[Dialog::idOfResponse($response)] ?? null;
    }

    public function trackIncomingCall(InviteServerTransaction $transaction, Call $call): void
    {
        $this->incomingCalls[$transaction->key()] = $call;
        $transaction->onTerminated(function () use ($transaction): void {
            unset($this->incomingCalls[$transaction->key()]);
        });
    }

    public function incomingCallFor(InviteServerTransaction $transaction): ?Call
    {
        return $this->incomingCalls[$transaction->key()] ?? null;
    }

    public function awaitNotifyFor(Subscription $subscription): void
    {
        $this->pendingSubscriptions[spl_object_id($subscription)] = $subscription;
    }

    public function stopAwaitingNotifyFor(Subscription $subscription): void
    {
        unset($this->pendingSubscriptions[spl_object_id($subscription)]);
    }

    public function subscriptionAwaitingNotify(Request $notify): ?Subscription
    {
        foreach ($this->pendingSubscriptions as $subscription) {
            if ($subscription->matchesNotify($notify)) {
                return $subscription;
            }
        }

        return null;
    }
}
