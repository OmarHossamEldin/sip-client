<?php

namespace Reneknox\Sip\Client;

use Amp\Cancellation;
use Amp\DeferredFuture;
use Closure;
use Reneknox\Sip\Account\Account;
use Reneknox\Sip\Behaviour\MessageBehaviour;
use Reneknox\Sip\Behaviour\OptionsBehaviour;
use Reneknox\Sip\Call\Call;
use Reneknox\Sip\Call\Enums\CallOutcome;
use Reneknox\Sip\Message\Enums\Method;
use Reneknox\Sip\Message\Exchange;
use Reneknox\Sip\Message\NameAddress;
use Reneknox\Sip\Message\Request;
use Reneknox\Sip\Message\Response;
use Reneknox\Sip\Message\Via;
use Reneknox\Sip\Messaging\IncomingMessage;
use Reneknox\Sip\Publication\Publication;
use Reneknox\Sip\Registration\Registration;
use Reneknox\Sip\Subscription\Subscription;
use Reneknox\Sip\Testing\RawCapture;
use Reneknox\Sip\Testing\RawExchange;
use Reneknox\Sip\Testing\RawMessage;
use Reneknox\Sip\Transaction\Timers;
use Reneknox\Sip\Transport\Enums\Protocol;
use Reneknox\Sip\Transport\LocalAddress;
use Reneknox\Sip\Transport\StreamTransport;
use Reneknox\Sip\Transport\TlsOptions;
use Reneknox\Sip\Transport\Transport;
use Reneknox\Sip\Transport\UdpTransport;
use Reneknox\Sip\UserAgent\UserAgent;
use Throwable;

final class Client
{
    private readonly UserAgent $agent;

    private readonly Registration $registration;

    /** @var array<int, Call> */
    private array $calls = [];

    /** @var array<int, Subscription> */
    private array $subscriptions = [];

    /** @var array<int, Publication> */
    private array $publications = [];

    /** @var list<Closure(Call): void> */
    private array $callListeners = [];

    /** @var DeferredFuture<null> */
    private DeferredFuture $closed;

    public function __construct(Account $account, ?Transport $transport = null, Timers $timers = new Timers)
    {
        $transport ??= UdpTransport::bind(LocalAddress::towards($account->host));

        $this->agent = new UserAgent($account, $transport, $timers);
        $this->registration = new Registration($this->agent);
        $this->closed = new DeferredFuture;
    }

    public static function connect(
        string $host,
        string $username,
        string $password,
        Protocol $protocol = Protocol::Udp,
        ?int $port = null,
        ?string $domain = null,
        ?string $displayName = null,
        ?string $authUsername = null,
        int $localPort = 0,
        TlsOptions $tls = new TlsOptions,
        ?Transport $transport = null,
        Timers $timers = new Timers,
    ): self {
        $account = new Account($host, $username, $password, $port ?? $protocol->defaultPort(), $domain, $displayName, $authUsername);

        return $transport === null
            ? self::forAccount($account, $protocol, $tls, $localPort, $timers)
            : new self($account, $transport, $timers);
    }

    public static function forAccount(
        Account $account,
        Protocol $protocol = Protocol::Udp,
        TlsOptions $tls = new TlsOptions,
        int $localPort = 0,
        Timers $timers = new Timers,
    ): self {
        return new self($account, self::openTransport($protocol, $account->host, $localPort, $tls), $timers);
    }

    private static function openTransport(Protocol $protocol, string $host, int $localPort, TlsOptions $tls): Transport
    {
        $localHost = LocalAddress::towards($host);

        return match ($protocol) {
            Protocol::Udp => UdpTransport::bind($localHost, $localPort),
            Protocol::Tcp => StreamTransport::tcp($localHost, $localPort),
            Protocol::Tls => StreamTransport::tls($localHost, $tls, $localPort),
        };
    }

    public function account(): Account
    {
        return $this->agent->account;
    }

    public function userAgent(): UserAgent
    {
        return $this->agent;
    }

    /**
     * @param  null|Closure(Call): void  $onRinging
     * @param  null|Closure(Call): void  $onAnswered
     * @param  null|Closure(Call, CallOutcome): void  $onEnded
     */
    public function call(
        string $to,
        float $ringFor = 30.0,
        ?Closure $onRinging = null,
        ?Closure $onAnswered = null,
        ?Closure $onEnded = null,
    ): Call {
        $call = $this->track(Call::dial($this->agent, $this->agent->account->target($to), $ringFor));

        if ($onRinging !== null) {
            $call->onRinging($onRinging);
        }
        if ($onAnswered !== null) {
            $call->onAnswered($onAnswered);
        }
        if ($onEnded !== null) {
            $call->onEnded($onEnded);
        }

        return $call;
    }

    public function ring(string $to, float $for = 5.0): CallOutcome
    {
        return $this->call($to, ringFor: $for, onAnswered: fn (Call $call) => $call->hangUp())->waitUntilEnded();
    }

    /** @return list<Call> */
    public function calls(): array
    {
        return array_values($this->calls);
    }

    public function register(int $expires = 3600): Registration
    {
        $this->registration->register($expires);

        return $this->registration;
    }

    public function registration(): Registration
    {
        return $this->registration;
    }

    public function unregister(): bool
    {
        return $this->registration->unregister();
    }

    public function unregisterAll(): bool
    {
        return $this->registration->unregisterAll();
    }

    /** @return list<NameAddress> */
    public function bindings(): array
    {
        return $this->registration->bindings();
    }

    public function ping(?string $to = null): Response
    {
        $target = $to === null ? $this->agent->account->registrar() : $this->agent->account->target($to);

        return $this->agent->send($this->agent->behaviour(OptionsBehaviour::class)->request($target))->response;
    }

    public function sendMessage(string $to, string $text, string $contentType = 'text/plain'): bool
    {
        $request = $this->agent->behaviour(MessageBehaviour::class)->request($this->agent->account->target($to), $text, $contentType);

        return $this->agent->send($request)->succeeded();
    }

    /** @param null|Closure(Subscription, Request): void $onNotify */
    public function subscribe(string $to, string $event, int $expires = 3600, ?Closure $onNotify = null, ?string $accept = null): Subscription
    {
        $subscription = new Subscription($this->agent, $this->agent->account->target($to), $event, $expires, $accept);
        if ($onNotify !== null) {
            $subscription->onNotify($onNotify);
        }

        $this->subscriptions[spl_object_id($subscription)] = $subscription;
        $subscription->subscribe();

        return $subscription;
    }

    public function publish(string $event, string $body, string $contentType, int $expires = 3600): Publication
    {
        $publication = new Publication($this->agent, $event, $body, $contentType, $expires);
        $this->publications[spl_object_id($publication)] = $publication;
        $publication->publish();

        return $publication;
    }

    /** @param array<string, string|list<string>> $headers */
    public function request(Method $method, string $to, array $headers = [], string $body = '', ?string $contentType = null): Exchange
    {
        $request = $this->agent->outOfDialogRequest($method, $this->agent->account->target($to));
        foreach ($headers as $name => $value) {
            $request = is_array($value) ? $request->withHeaderValues($name, $value) : $request->withHeader($name, $value);
        }

        return $this->agent->send($body === '' ? $request : $request->withBody($body, $contentType));
    }

    /** @param Closure(Call): void $listener */
    public function onIncomingCall(Closure $listener): self
    {
        $this->agent->events()->onIncomingCall(function (Call $call) use ($listener): void {
            $listener($this->track($call));
        });

        return $this;
    }

    /** @param Closure(Call): void $listener */
    public function onCall(Closure $listener): self
    {
        $this->callListeners[] = $listener;

        return $this;
    }

    /** @param Closure(IncomingMessage): void $listener */
    public function onMessage(Closure $listener): self
    {
        $this->agent->events()->onMessage($listener);

        return $this;
    }

    /** @param Closure(Throwable): void $listener */
    public function onError(Closure $listener): self
    {
        $this->agent->events()->onError($listener);

        return $this;
    }

    /** @param Closure(string $direction, string $data): void $listener */
    public function onTrace(Closure $listener): self
    {
        $this->agent->onTrace($listener);

        return $this;
    }

    public function sendRaw(
        string $message,
        float $waitFor = 2.0,
        bool $untilFinalResponse = true,
        bool $tidy = true,
        ?string $host = null,
        ?int $port = null,
    ): RawExchange {
        $account = $this->agent->account;
        $data = RawMessage::fill($message, [
            'local_ip' => $this->agent->endpoint()->host(),
            'local_port' => (string) $this->agent->endpoint()->port(),
            'remote_ip' => $host ?? $account->host,
            'remote_port' => (string) ($port ?? $account->port),
            'transport' => $this->agent->endpoint()->protocol()->value,
            'username' => $account->username,
            'domain' => $account->domain,
            'branch' => Via::newBranch(),
            'call_id' => $this->agent->endpoint()->newCallId(),
            'tag' => $this->agent->endpoint()->newTag(),
        ], $tidy);

        $capture = new RawCapture(RawMessage::callId($data), $untilFinalResponse);
        $transactions = $this->agent->transactions();
        $listener = $capture->listener(...);
        $transactions->onTrace($listener);

        try {
            $transactions->sendRaw($data, $host ?? $account->host, $port ?? $account->port);
            $capture->wait($waitFor);
        } finally {
            $transactions->removeTraceListener($listener);
        }

        return new RawExchange($data, $capture->received());
    }

    public function listen(?Cancellation $cancellation = null): void
    {
        $this->closed->getFuture()->await($cancellation);
    }

    public function close(): void
    {
        if ($this->closed->isComplete()) {
            return;
        }

        foreach ($this->calls as $call) {
            if (! $call->status()->isOver()) {
                $call->hangUp();
                $this->quietly(fn () => $call->waitUntilEnded());
            }
        }

        foreach ($this->subscriptions as $subscription) {
            $this->quietly(fn () => $subscription->unsubscribe());
        }

        foreach ($this->publications as $publication) {
            $this->quietly(fn () => $publication->remove());
        }

        if ($this->registration->isRegistered()) {
            $this->quietly(fn () => $this->registration->unregister());
        }

        $this->registration->stopRefreshing();
        $this->agent->close();
        $this->closed->complete(null);
    }

    private function track(Call $call): Call
    {
        $this->calls[spl_object_id($call)] = $call;
        $call->onEnded(function (Call $ended): void {
            unset($this->calls[spl_object_id($ended)]);
        });

        foreach ($this->callListeners as $listener) {
            $listener($call);
        }

        return $call;
    }

    private function quietly(Closure $task): void
    {
        try {
            $task();
        } catch (Throwable $error) {
            $this->agent->events()->reportError($error);
        }
    }
}
