<?php

namespace Reneknox\Sip\UserAgent;

use Closure;
use Reneknox\Sip\Account\Account;
use Reneknox\Sip\Auth\Challenge;
use Reneknox\Sip\Auth\DigestAuthenticator;
use Reneknox\Sip\Message\Enums\Method;
use Reneknox\Sip\Message\Exchange;
use Reneknox\Sip\Message\Request;
use Reneknox\Sip\Message\Response;
use Reneknox\Sip\Transaction\ClientTransaction;
use Reneknox\Sip\Transaction\TransactionLayer;

/**
 * Sends requests to the account's server, answering digest challenges along the way.
 */
final class RequestSender
{
    private const MAX_AUTHENTICATION_ATTEMPTS = 3;

    public function __construct(
        private readonly Account $account,
        private readonly TransactionLayer $transactions,
        private readonly MessageDecorator $decorator,
        private readonly DigestAuthenticator $authenticator,
    ) {}

    /**
     * @param  null|Closure(Response): void  $onProvisional
     * @param  null|Closure(ClientTransaction): void  $onTransaction
     */
    public function send(Request $request, ?Closure $onProvisional = null, ?Closure $onTransaction = null): Exchange
    {
        $request = $this->prepare($request);
        $challengedRealms = [];

        for ($attempt = 1; ; $attempt++) {
            $transaction = $this->start($request);
            if ($onProvisional !== null) {
                $transaction->onProvisional($onProvisional);
            }
            if ($onTransaction !== null) {
                $onTransaction($transaction);
            }

            $response = $transaction->awaitFinal();
            $challenge = $response->isChallenge() ? Challenge::fromResponse($response) : null;
            $realmKey = $challenge === null ? null : ($challenge->forProxy ? 'proxy:' : 'www:').$challenge->realm;

            if ($challenge === null || $attempt >= self::MAX_AUTHENTICATION_ATTEMPTS
                || (isset($challengedRealms[$realmKey]) && ! $challenge->stale)) {
                if ($challenge !== null) {
                    $this->authenticator->forget($challenge);
                }

                return new Exchange($request, $response, $transaction->failedLocally());
            }

            $challengedRealms[$realmKey] = true;
            $this->authenticator->remember($challenge);
            $request = $this->authenticator->authorize($this->decorator->nextAttempt($request), $challenge);
        }
    }

    public function startTransaction(Request $request): ClientTransaction
    {
        return $this->start($request->is(Method::CANCEL) ? $request : $this->prepare($request));
    }

    public function sendAck(Request $ack): Request
    {
        $ack = $this->prepare($ack);
        $this->resend($ack);

        return $ack;
    }

    public function resend(Request $request): void
    {
        $this->transactions->sendStateless($request, $this->account->host, $this->account->port);
    }

    private function prepare(Request $request): Request
    {
        $request = $this->decorator->request($request);

        if ($request->is(Method::ACK) || $request->is(Method::CANCEL)) {
            return $request;
        }

        return $this->authenticator->authorizeWithKnownChallenges($request);
    }

    private function start(Request $request): ClientTransaction
    {
        return $this->transactions->startClientTransaction($request, $this->account->host, $this->account->port);
    }
}
