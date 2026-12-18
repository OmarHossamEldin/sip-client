<?php

namespace Reneknox\Sip\Testing;

use Reneknox\Sip\Client\Client;
use Stringable;
use Throwable;

/**
 * What a load test measured: request and call samples, iterations and errors, and the figures drawn from them.
 */
final class Statistics implements Stringable
{
    private readonly float $startedAt;

    private ?float $finishedAt = null;

    /** @var list<RequestSample> */
    private array $requests = [];

    /** @var list<CallTimer> */
    private array $callTimers = [];

    /** @var list<float> */
    private array $iterations = [];

    /** @var list<Throwable> */
    private array $errors = [];

    public function __construct()
    {
        $this->startedAt = Clock::now();
    }

    public static function watching(Client ...$clients): self
    {
        $statistics = new self;
        foreach ($clients as $client) {
            $statistics->watch($client);
        }

        return $statistics;
    }

    public function watch(Client $client): self
    {
        (new StatisticsRecorder($this))->watch($client);

        return $this;
    }

    public function stop(): self
    {
        $this->finishedAt ??= Clock::now();

        return $this;
    }

    public function isRecording(): bool
    {
        return $this->finishedAt === null;
    }

    /** @param float $startedAt a Clock::now() reading */
    public function recordRequest(string $method, int $status, float $startedAt, float $seconds, ?float $firstResponseAfter, bool $generatedLocally): void
    {
        $this->requests[] = new RequestSample($method, $status, $startedAt - $this->startedAt, $seconds, $firstResponseAfter, $generatedLocally);
    }

    public function recordCall(CallTimer $timer): void
    {
        $this->callTimers[] = $timer;
    }

    public function recordIteration(float $seconds, ?Throwable $error = null): void
    {
        $this->iterations[] = $seconds;
        if ($error !== null) {
            $this->errors[] = $error;
        }
    }

    public function elapsed(): float
    {
        return ($this->finishedAt ?? Clock::now()) - $this->startedAt;
    }

    /** @return list<RequestSample> */
    public function requests(?string $method = null): array
    {
        $method = $method === null ? null : strtoupper($method);

        return array_values(array_filter($this->requests, fn (RequestSample $sample) => $method === null || $sample->method === $method));
    }

    /** @return list<CallSample> outgoing and incoming calls, in the order they started */
    public function allCalls(): array
    {
        $now = $this->finishedAt ?? Clock::now();

        return array_values(array_filter(array_map(fn (CallTimer $timer) => $timer->sample($this->startedAt, $now), $this->callTimers)));
    }

    /** @return list<CallSample> */
    public function calls(): array
    {
        return array_values(array_filter($this->allCalls(), fn (CallSample $sample) => ! $sample->incoming));
    }

    /** @return list<CallSample> */
    public function incomingCalls(): array
    {
        return array_values(array_filter($this->allCalls(), fn (CallSample $sample) => $sample->incoming));
    }

    /** @return list<Throwable> */
    public function errors(): array
    {
        return $this->errors;
    }

    public function iterations(): int
    {
        return count($this->iterations);
    }

    /** @return array<int, int> */
    public function statuses(?string $method = null): array
    {
        $statuses = [];
        foreach ($this->requests($method) as $sample) {
            $statuses[$sample->status] = ($statuses[$sample->status] ?? 0) + 1;
        }
        ksort($statuses);

        return $statuses;
    }

    /** @return array<string, int> */
    public function outcomes(): array
    {
        $outcomes = [];
        foreach ($this->calls() as $sample) {
            $outcomes[$sample->outcome->value] = ($outcomes[$sample->outcome->value] ?? 0) + 1;
        }
        arsort($outcomes);

        return $outcomes;
    }

    public function answeredCalls(): int
    {
        return count(array_filter($this->calls(), fn (CallSample $sample) => $sample->outcome->wasAnswered()));
    }

    public function responseTime(?string $method = null): Timing
    {
        return Timing::of(array_map(fn (RequestSample $sample) => $sample->seconds, $this->requests($method)));
    }

    public function timeToRinging(): Timing
    {
        return Timing::of(array_filter(array_map(fn (CallSample $sample) => $sample->ringingAfter, $this->calls()), is_float(...)));
    }

    public function timeToAnswer(): Timing
    {
        return Timing::of(array_filter(array_map(fn (CallSample $sample) => $sample->answeredAfter, $this->calls()), is_float(...)));
    }

    public function talkTime(): Timing
    {
        return Timing::of(array_filter(array_map(fn (CallSample $sample) => $sample->talkSeconds(), $this->calls()), is_float(...)));
    }

    public function iterationTime(): Timing
    {
        return Timing::of($this->iterations);
    }

    public function perSecond(int $count): float
    {
        $elapsed = $this->elapsed();

        return $elapsed > 0 ? $count / $elapsed : 0.0;
    }

    public function report(): string
    {
        return (new StatisticsReport($this))->render();
    }

    public function toCsv(): string
    {
        return (new StatisticsCsv($this))->render();
    }

    public function saveCsv(string $path): void
    {
        (new StatisticsCsv($this))->save($path);
    }

    public function __toString(): string
    {
        return $this->report();
    }
}
