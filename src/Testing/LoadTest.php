<?php

namespace Reneknox\Sip\Testing;

use Amp\Cancellation;
use Amp\CancelledException;
use Closure;
use InvalidArgumentException;
use Reneknox\Sip\Call\Call;
use Reneknox\Sip\Client\Client;
use Reneknox\Sip\Client\ClientPool;
use Revolt\EventLoop;
use Throwable;

use function Amp\async;
use function Amp\delay;
use function Amp\Future\awaitAll;

final class LoadTest
{
    /** @var non-empty-list<Client> */
    private readonly array $clients;

    /** @param Client|ClientPool|list<Client> $clients */
    public function __construct(
        Client|ClientPool|array $clients,
        private readonly int $total,
        private readonly ?float $rate = null,
        private readonly int $concurrency = 10,
    ) {
        $list = match (true) {
            $clients instanceof Client => [$clients],
            $clients instanceof ClientPool => $clients->clients(),
            default => $clients,
        };

        if ($list === []) {
            throw new InvalidArgumentException('A load test needs at least one client');
        }
        if ($total < 1 || $concurrency < 1 || ($rate !== null && $rate <= 0)) {
            throw new InvalidArgumentException('Total, rate and concurrency must be positive');
        }

        $this->clients = $list;
    }

    /** @param Closure(Client, int): mixed $scenario */
    public function run(Closure $scenario, ?Cancellation $cancellation = null): Statistics
    {
        $statistics = Statistics::watching(...$this->clients);
        $limiter = new Limiter($this->concurrency);
        $started = hrtime(true) / 1e9;
        $running = [];

        try {
            for ($number = 0; $number < $this->total; $number++) {
                $cancellation?->throwIfRequested();
                if ($this->rate !== null) {
                    $wait = $started + $number / $this->rate - hrtime(true) / 1e9;
                    if ($wait > 0) {
                        delay($wait, cancellation: $cancellation);
                    }
                }

                $limiter->acquire();
                $client = $this->clients[$number % count($this->clients)];
                $running[] = async(function () use ($scenario, $client, $number, $statistics, $limiter): void {
                    $began = hrtime(true) / 1e9;
                    try {
                        $scenario($client, $number);
                        $statistics->recordIteration(hrtime(true) / 1e9 - $began);
                    } catch (Throwable $error) {
                        $statistics->recordIteration(hrtime(true) / 1e9 - $began, $error);
                    } finally {
                        $limiter->release();
                    }
                });
            }
        } catch (CancelledException) {
        }

        awaitAll($running);

        return $statistics->stop();
    }

    /** @param string|list<string>|Closure(int): string $to */
    public function calls(string|array|Closure $to, float $holdFor = 1.0, float $ringFor = 30.0, ?Cancellation $cancellation = null): Statistics
    {
        return $this->run(function (Client $client, int $number) use ($to, $holdFor, $ringFor): void {
            $client->call(self::target($to, $number), ringFor: $ringFor, onAnswered: function (Call $call) use ($holdFor): void {
                EventLoop::delay($holdFor, function () use ($call): void {
                    if (! $call->status()->isOver()) {
                        $call->hangUp();
                    }
                });
            })->waitUntilEnded();
        }, $cancellation);
    }

    /** @param null|string|list<string>|Closure(int): string $to */
    public function pings(string|array|Closure|null $to = null, ?Cancellation $cancellation = null): Statistics
    {
        return $this->run(fn (Client $client, int $number) => $client->ping($to === null ? null : self::target($to, $number)), $cancellation);
    }

    /** @param string|list<string>|Closure(int): string $to */
    public function messages(string|array|Closure $to, string $text = 'load test', ?Cancellation $cancellation = null): Statistics
    {
        return $this->run(fn (Client $client, int $number) => $client->sendMessage(self::target($to, $number), $text), $cancellation);
    }

    /** @param string|list<string>|Closure(int): string $to */
    private static function target(string|array|Closure $to, int $number): string
    {
        return match (true) {
            $to instanceof Closure => $to($number),
            is_array($to) => $to[$number % max(1, count($to))] ?? throw new InvalidArgumentException('No targets were given'),
            default => $to,
        };
    }
}
