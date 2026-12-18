<?php

namespace Reneknox\Sip\UserAgent;

use Closure;
use Reneknox\Sip\Account\Account;
use Reneknox\Sip\Auth\DigestAuthenticator;
use Reneknox\Sip\Behaviour\AckBehaviour;
use Reneknox\Sip\Behaviour\Behaviour;
use Reneknox\Sip\Message\Enums\Method;
use Reneknox\Sip\Message\Exchange;
use Reneknox\Sip\Message\NameAddress;
use Reneknox\Sip\Message\Request;
use Reneknox\Sip\Message\Response;
use Reneknox\Sip\Message\Uri;
use Reneknox\Sip\Transaction\ClientTransaction;
use Reneknox\Sip\Transaction\Timers;
use Reneknox\Sip\Transaction\TransactionLayer;
use Reneknox\Sip\Transport\Transport;

/**
 * One SIP endpoint for one account: wires its parts together and is what calls, subscriptions and behaviours talk to.
 */
final class UserAgent
{
    public const NAME = 'reneknox/sip-client';

    private readonly TransactionLayer $transactions;

    private readonly LocalEndpoint $endpoint;

    private readonly BehaviourRegistry $behaviours;

    private readonly DialogRegistry $dialogs;

    private readonly EventHub $events;

    private readonly MessageDecorator $decorator;

    private readonly RequestFactory $requests;

    private readonly RequestSender $sender;

    public function __construct(
        public readonly Account $account,
        private readonly Transport $transport,
        Timers $timers = new Timers,
    ) {
        $this->transactions = new TransactionLayer($transport, $timers);
        $this->endpoint = new LocalEndpoint($account, $transport);
        $this->behaviours = new BehaviourRegistry($this);
        $this->dialogs = new DialogRegistry;
        $this->events = new EventHub;
        $this->decorator = new MessageDecorator($this->endpoint, $this->behaviours);
        $this->requests = new RequestFactory($account, $this->endpoint);
        $this->sender = new RequestSender(
            $account,
            $this->transactions,
            $this->decorator,
            new DigestAuthenticator($account->authUsername, $account->password),
        );

        $router = new IncomingRequestRouter($this, $this->behaviours, $this->dialogs, $this->events);
        $this->transactions->onRequest($router->receiveRequest(...));
        $this->transactions->onStrayResponse($router->receiveStrayResponse(...));
    }

    /**
     * @template T of Behaviour
     *
     * @param  class-string<T>  $class
     * @return T
     */
    public function behaviour(string $class): Behaviour
    {
        return $this->behaviours->get($class);
    }

    public function ack(): AckBehaviour
    {
        return $this->behaviours->ack();
    }

    public function allowedMethods(): string
    {
        return $this->behaviours->allowedMethods();
    }

    public function transactions(): TransactionLayer
    {
        return $this->transactions;
    }

    public function timers(): Timers
    {
        return $this->transactions->timers();
    }

    public function endpoint(): LocalEndpoint
    {
        return $this->endpoint;
    }

    public function dialogs(): DialogRegistry
    {
        return $this->dialogs;
    }

    public function events(): EventHub
    {
        return $this->events;
    }

    public function localContact(): NameAddress
    {
        return $this->endpoint->contact();
    }

    public function outOfDialogRequest(Method $method, Uri $target, ?NameAddress $to = null, ?string $callId = null, int $sequence = 1): Request
    {
        return $this->requests->outOfDialog($method, $target, $to, $callId, $sequence);
    }

    /**
     * @param  null|Closure(Response): void  $onProvisional
     * @param  null|Closure(ClientTransaction): void  $onTransaction
     */
    public function send(Request $request, ?Closure $onProvisional = null, ?Closure $onTransaction = null): Exchange
    {
        return $this->sender->send($request, $onProvisional, $onTransaction);
    }

    public function startTransaction(Request $request): ClientTransaction
    {
        return $this->sender->startTransaction($request);
    }

    public function sendAck(Request $ack): Request
    {
        return $this->sender->sendAck($ack);
    }

    public function resend(Request $request): void
    {
        $this->sender->resend($request);
    }

    public function sendResponse(Response $response): void
    {
        $this->transactions->sendResponse($response);
    }

    public function decorateResponse(Response $response): Response
    {
        return $this->decorator->response($response);
    }

    /** @param Closure(string $direction, string $data): void $listener */
    public function onTrace(Closure $listener): void
    {
        $this->transactions->onTrace($listener);
    }

    public function close(): void
    {
        $this->transport->close();
    }
}
