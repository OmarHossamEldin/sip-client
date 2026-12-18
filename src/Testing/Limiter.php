<?php

namespace Reneknox\Sip\Testing;

use Amp\DeferredFuture;
use Closure;
use InvalidArgumentException;
use Throwable;

use function Amp\async;
use function Amp\Future\awaitAll;

final class Limiter
{
    private int $active = 0;

    /** @var list<DeferredFuture<null>> */
    private array $waiting = [];

    public function __construct(private readonly int $limit)
    {
        if ($limit < 1) {
            throw new InvalidArgumentException('The concurrency limit must be at least 1');
        }
    }

    /**
     * @template TKey of array-key
     * @template TValue
     *
     * @param  array<TKey, Closure(): TValue>  $tasks
     * @return array<TKey, TValue|Throwable>
     */
    public static function runAll(array $tasks, int $limit): array
    {
        $limiter = new self($limit);
        $futures = [];
        foreach ($tasks as $key => $task) {
            $limiter->acquire();
            $futures[$key] = async(function () use ($task, $limiter): mixed {
                try {
                    return $task();
                } finally {
                    $limiter->release();
                }
            });
        }

        [$errors, $values] = awaitAll($futures);

        $results = [];
        foreach ($tasks as $key => $task) {
            $results[$key] = $errors[$key] ?? $values[$key];
        }

        return $results;
    }

    public function acquire(): void
    {
        while ($this->active >= $this->limit) {
            /** @var DeferredFuture<null> $turn */
            $turn = new DeferredFuture;
            $this->waiting[] = $turn;
            $turn->getFuture()->await();
        }

        $this->active++;
    }

    public function release(): void
    {
        $this->active--;
        $next = array_shift($this->waiting);
        $next?->complete(null);
    }

    public function active(): int
    {
        return $this->active;
    }
}
