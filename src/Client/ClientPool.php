<?php

namespace Reneknox\Sip\Client;

use ArrayIterator;
use Closure;
use Countable;
use InvalidArgumentException;
use IteratorAggregate;
use Reneknox\Sip\Account\Account;
use Reneknox\Sip\Testing\Limiter;
use Reneknox\Sip\Transaction\Timers;
use Reneknox\Sip\Transport\Enums\Protocol;
use Reneknox\Sip\Transport\TlsOptions;
use Reneknox\Sip\Transport\Transport;
use Throwable;
use Traversable;

/** @implements IteratorAggregate<string, Client> */
final class ClientPool implements Countable, IteratorAggregate
{
    /** @var array<string, Client> */
    private readonly array $clients;

    /** @param list<Client> $clients */
    public function __construct(array $clients)
    {
        $byUsername = [];
        foreach ($clients as $client) {
            $byUsername[$client->account()->username] = $client;
        }
        $this->clients = $byUsername;
    }

    /**
     * @param  list<Account>  $accounts
     * @param  null|Closure(Account): Transport  $transport
     */
    public static function connect(
        array $accounts,
        Protocol $protocol = Protocol::Udp,
        TlsOptions $tls = new TlsOptions,
        Timers $timers = new Timers,
        ?Closure $transport = null,
    ): self {
        return new self(array_map(
            fn (Account $account) => $transport === null
                ? Client::forAccount($account, $protocol, $tls, timers: $timers)
                : new Client($account, $transport($account), $timers),
            $accounts,
        ));
    }

    /** @return list<Client> */
    public function clients(): array
    {
        return array_values($this->clients);
    }

    public function client(string $username): Client
    {
        return $this->clients[$username] ?? throw new InvalidArgumentException("No client for {$username} in this pool");
    }

    /** @return list<Client> */
    public function registered(): array
    {
        return array_values(array_filter($this->clients, fn (Client $client) => $client->registration()->isRegistered()));
    }

    /** @return array<string, Throwable|bool> */
    public function registerAll(int $expires = 3600, int $concurrency = 20): array
    {
        return $this->onEach(fn (Client $client) => $client->register($expires)->isRegistered(), $concurrency);
    }

    /** @return array<string, Throwable|bool> */
    public function unregisterAll(int $concurrency = 20): array
    {
        return $this->onEach(fn (Client $client) => $client->unregister(), $concurrency);
    }

    /**
     * @template T
     *
     * @param  Closure(Client): T  $task
     * @return array<string, T|Throwable>
     */
    public function onEach(Closure $task, int $concurrency = 20): array
    {
        return Limiter::runAll(array_map(fn (Client $client) => fn () => $task($client), $this->clients), $concurrency);
    }

    public function close(int $concurrency = 20): void
    {
        $this->onEach(fn (Client $client) => $client->close(), $concurrency);
    }

    public function count(): int
    {
        return count($this->clients);
    }

    public function getIterator(): Traversable
    {
        return new ArrayIterator($this->clients);
    }
}
