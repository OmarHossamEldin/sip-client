<?php

namespace Reneknox\Sip\UserAgent;

use Closure;
use InvalidArgumentException;
use Reneknox\Sip\Account\Account;
use Reneknox\Sip\Auth\Challenge;
use Reneknox\Sip\Auth\DigestAuthenticator;
use Reneknox\Sip\Behaviour\AckBehaviour;
use Reneknox\Sip\Behaviour\Behaviour;
use Reneknox\Sip\Behaviour\ByeBehaviour;
use Reneknox\Sip\Behaviour\CancelBehaviour;
use Reneknox\Sip\Behaviour\IncomingRequest;
use Reneknox\Sip\Behaviour\InfoBehaviour;
use Reneknox\Sip\Behaviour\InviteBehaviour;
use Reneknox\Sip\Behaviour\MessageBehaviour;
use Reneknox\Sip\Behaviour\NotifyBehaviour;
use Reneknox\Sip\Behaviour\OptionsBehaviour;
use Reneknox\Sip\Behaviour\PrackBehaviour;
use Reneknox\Sip\Behaviour\PublishBehaviour;
use Reneknox\Sip\Behaviour\ReferBehaviour;
use Reneknox\Sip\Behaviour\RegisterBehaviour;
use Reneknox\Sip\Behaviour\SubscribeBehaviour;
use Reneknox\Sip\Behaviour\UpdateBehaviour;
use Reneknox\Sip\Call\Call;
use Reneknox\Sip\Dialog\Dialog;
use Reneknox\Sip\Dialog\DialogUsage;
use Reneknox\Sip\Message\Enums\Method;
use Reneknox\Sip\Message\Exchange;
use Reneknox\Sip\Message\NameAddress;
use Reneknox\Sip\Message\Request;
use Reneknox\Sip\Message\Response;
use Reneknox\Sip\Message\Uri;
use Reneknox\Sip\Message\Via;
use Reneknox\Sip\Messaging\IncomingMessage;
use Reneknox\Sip\Subscription\Subscription;
use Reneknox\Sip\Transaction\ClientTransaction;
use Reneknox\Sip\Transaction\InviteServerTransaction;
use Reneknox\Sip\Transaction\ServerTransaction;
use Reneknox\Sip\Transaction\Timers;
use Reneknox\Sip\Transaction\TransactionLayer;
use Reneknox\Sip\Transport\Enums\Protocol;
use Reneknox\Sip\Transport\Transport;
use Throwable;

use function Amp\async;

final class UserAgent
{
    public const NAME = 'reneknox/sip-client';

    private const SUPPORTED_EXTENSIONS = ['100rel'];

    private const MAX_AUTHENTICATION_ATTEMPTS = 3;

    private readonly TransactionLayer $transactions;

    private readonly DigestAuthenticator $authenticator;

    private readonly AckBehaviour $ack;

    /** @var array<string, Behaviour> */
    private array $behaviours = [];

    /** @var array<string, DialogUsage> */
    private array $dialogs = [];

    /** @var array<string, Call> */
    private array $incomingCalls = [];

    /** @var array<int, Subscription> */
    private array $pendingSubscriptions = [];

    /** @var list<Closure(Call): void> */
    private array $incomingCallListeners = [];

    /** @var list<Closure(IncomingMessage): void> */
    private array $messageListeners = [];

    /** @var list<Closure(Throwable): void> */
    private array $errorListeners = [];

    public function __construct(
        public readonly Account $account,
        private readonly Transport $transport,
        Timers $timers = new Timers,
    ) {
        $this->transactions = new TransactionLayer($transport, $timers);
        $this->authenticator = new DigestAuthenticator($account->authUsername, $account->password);
        $this->ack = new AckBehaviour;

        foreach ([
            InviteBehaviour::class, CancelBehaviour::class, ByeBehaviour::class, RegisterBehaviour::class,
            OptionsBehaviour::class, MessageBehaviour::class, InfoBehaviour::class, ReferBehaviour::class,
            SubscribeBehaviour::class, NotifyBehaviour::class, PublishBehaviour::class, UpdateBehaviour::class,
            PrackBehaviour::class,
        ] as $class) {
            $behaviour = new $class($this);
            $this->behaviours[$behaviour->method()->value] = $behaviour;
        }

        $this->transactions->onRequest($this->receiveRequest(...));
        $this->transactions->onStrayResponse($this->receiveStrayResponse(...));
    }

    /**
     * @template T of Behaviour
     *
     * @param  class-string<T>  $class
     * @return T
     */
    public function behaviour(string $class): Behaviour
    {
        foreach ($this->behaviours as $behaviour) {
            if ($behaviour instanceof $class) {
                return $behaviour;
            }
        }

        throw new InvalidArgumentException("Unknown behaviour {$class}");
    }

    public function ack(): AckBehaviour
    {
        return $this->ack;
    }

    public function transactions(): TransactionLayer
    {
        return $this->transactions;
    }

    public function timers(): Timers
    {
        return $this->transactions->timers();
    }

    public function localHost(): string
    {
        return $this->transport->localHost();
    }

    public function localPort(): int
    {
        return $this->transport->localPort();
    }

    public function protocol(): Protocol
    {
        return $this->transport->protocol();
    }

    public function localContact(): NameAddress
    {
        $transport = $this->transport->protocol()->uriParameter();
        $parameters = $transport === null ? [] : ['transport' => $transport];

        return new NameAddress(new Uri($this->account->username, $this->transport->localHost(), $this->transport->localPort(), $parameters));
    }

    public function newTag(): string
    {
        return bin2hex(random_bytes(8));
    }

    public function newCallId(): string
    {
        return bin2hex(random_bytes(16)).'@'.$this->transport->localHost();
    }

    public function allowedMethods(): string
    {
        $methods = ['ACK'];
        foreach ($this->behaviours as $name => $behaviour) {
            if ($behaviour->acceptsIncoming()) {
                $methods[] = $name;
            }
        }

        return implode(', ', $methods);
    }

    public function outOfDialogRequest(Method $method, Uri $target, ?NameAddress $to = null, ?string $callId = null, int $sequence = 1): Request
    {
        $request = Request::create($method, $target)
            ->withHeader('From', (string) $this->account->identity()->withTag($this->newTag()))
            ->withHeader('To', (string) ($to ?? new NameAddress($target)))
            ->withHeader('Call-ID', $callId ?? $this->newCallId())
            ->withHeader('CSeq', "{$sequence} {$method->value}");

        return $method->carriesContact() ? $request->withHeader('Contact', (string) $this->localContact()) : $request;
    }

    /**
     * @param  null|Closure(Response): void  $onProvisional
     * @param  null|Closure(ClientTransaction): void  $onTransaction
     */
    public function send(Request $request, ?Closure $onProvisional = null, ?Closure $onTransaction = null): Exchange
    {
        $request = $this->prepare($request);
        $challengedRealms = [];

        for ($attempt = 1; ; $attempt++) {
            $transaction = $this->startPrepared($request);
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
            $request = $this->authenticator->authorize($this->nextAttempt($request), $challenge);
        }
    }

    public function startTransaction(Request $request): ClientTransaction
    {
        return $this->startPrepared($request->is(Method::CANCEL) ? $request : $this->prepare($request));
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

    public function sendResponse(Response $response): void
    {
        $this->transactions->sendResponse($response);
    }

    public function decorateResponse(Response $response): Response
    {
        $response = $response->withHeader('Server', self::NAME);
        $method = $response->cseq()->method;

        if ($response->status > 100 && $response->status < 300 && in_array($method, ['INVITE', 'SUBSCRIBE', 'UPDATE', 'REFER'], true) && ! $response->hasHeader('Contact')) {
            $response = $response->withHeader('Contact', (string) $this->localContact());
        }

        if (($response->isSuccess() && in_array($method, ['INVITE', 'OPTIONS'], true)) || $response->status === 405) {
            $response = $response->withHeader('Allow', $this->allowedMethods());
        }

        return $response;
    }

    public function registerDialog(DialogUsage $usage): void
    {
        $dialog = $usage->dialog();
        if ($dialog !== null) {
            $this->dialogs[$dialog->id()] = $usage;
        }
    }

    public function forgetDialog(DialogUsage $usage): void
    {
        $dialog = $usage->dialog();
        if ($dialog !== null) {
            unset($this->dialogs[$dialog->id()]);
        }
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

    /** @param Closure(Call): void $listener */
    public function onIncomingCall(Closure $listener): void
    {
        $this->incomingCallListeners[] = $listener;
    }

    /** @param Closure(IncomingMessage): void $listener */
    public function onMessage(Closure $listener): void
    {
        $this->messageListeners[] = $listener;
    }

    /** @param Closure(Throwable): void $listener */
    public function onError(Closure $listener): void
    {
        $this->errorListeners[] = $listener;
    }

    /** @param Closure(string $direction, string $data): void $listener */
    public function onTrace(Closure $listener): void
    {
        $this->transactions->onTrace($listener);
    }

    public function receiveIncomingCall(IncomingRequest $incoming): void
    {
        if ($this->incomingCallListeners === []) {
            $incoming->respond(480);

            return;
        }

        $call = Call::incoming($this, $incoming);
        foreach ($this->incomingCallListeners as $listener) {
            $this->defer(fn () => $listener($call));
        }
    }

    public function receiveMessage(IncomingMessage $message): void
    {
        foreach ($this->messageListeners as $listener) {
            $this->defer(fn () => $listener($message));
        }
    }

    public function defer(Closure $task): void
    {
        async(function () use ($task): void {
            try {
                $task();
            } catch (Throwable $error) {
                $this->reportError($error);
            }
        });
    }

    public function reportError(Throwable $error): void
    {
        if ($this->errorListeners === []) {
            trigger_error(self::NAME.': '.$error->getMessage(), E_USER_WARNING);

            return;
        }

        foreach ($this->errorListeners as $listener) {
            $listener($error);
        }
    }

    public function close(): void
    {
        $this->transport->close();
    }

    private function prepare(Request $request): Request
    {
        $request = $request
            ->withoutHeader('Via')
            ->withHeader('Max-Forwards', $request->header('Max-Forwards') ?? '70');

        $request = new Request(
            $request->method,
            $request->uri,
            $request->headers->withPrepended('Via', (string) $this->newVia()),
            $request->body,
        );

        if (! $request->hasHeader('User-Agent')) {
            $request = $request->withHeader('User-Agent', self::NAME);
        }

        if ($request->is(Method::INVITE) && ! $request->hasHeader('Allow')) {
            $request = $request->withHeader('Allow', $this->allowedMethods());
        }

        if ($request->is(Method::ACK) || $request->is(Method::CANCEL)) {
            return $request;
        }

        return $this->authenticator->authorizeWithKnownChallenges($request);
    }

    private function nextAttempt(Request $request): Request
    {
        $cseq = $request->cseq();

        return $request
            ->withTopVia($this->newVia())
            ->withHeader('CSeq', ($cseq->number + 1)." {$cseq->method}");
    }

    private function newVia(): Via
    {
        return Via::create($this->transport->localHost(), $this->transport->localPort(), Via::newBranch(), $this->transport->protocol()->value);
    }

    private function startPrepared(Request $request): ClientTransaction
    {
        return $this->transactions->startClientTransaction($request, $this->account->host, $this->account->port);
    }

    private function receiveRequest(Request $request, ?ServerTransaction $transaction): void
    {
        $this->defer(function () use ($request, $transaction): void {
            $usage = $this->dialogs[Dialog::idOfIncomingRequest($request)] ?? null;

            if ($transaction === null) {
                $this->ack->receive($request, $usage);

                return;
            }

            $this->handleRequest(new IncomingRequest($request, $transaction, $this, $usage));
        });
    }

    private function handleRequest(IncomingRequest $incoming): void
    {
        $request = $incoming->request;
        $dialog = $incoming->usage?->dialog();

        if ($dialog !== null && ! $dialog->acceptsRemoteSequence($request)) {
            $incoming->respond(500);

            return;
        }

        $unsupported = array_values(array_diff(
            array_map('strtolower', $request->headerValues('Require')),
            self::SUPPORTED_EXTENSIONS,
        ));
        if ($unsupported !== [] && ! $request->is(Method::CANCEL)) {
            $incoming->respond(420, ['Unsupported' => $unsupported]);

            return;
        }

        $behaviour = $this->behaviours[$request->method] ?? null;
        if ($behaviour === null) {
            $incoming->respond(501);

            return;
        }

        $behaviour->handle($incoming);
    }

    private function receiveStrayResponse(Response $response): void
    {
        if (! $response->isSuccess() || $response->cseq()->method !== 'INVITE') {
            return;
        }

        $usage = $this->dialogs[Dialog::idOfResponse($response)] ?? null;
        $usage?->receiveSuccessRetransmission($response);
    }
}
