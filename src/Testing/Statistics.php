<?php

namespace Reneknox\Sip\Testing;

use Reneknox\Sip\Call\Call;
use Reneknox\Sip\Client\Client;
use Reneknox\Sip\Message\Response;
use Reneknox\Sip\Transaction\ClientTransaction;
use RuntimeException;
use Stringable;
use Throwable;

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
        $this->startedAt = self::now();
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
        $client->userAgent()->transactions()->onClientTransaction($this->watchTransaction(...));
        $client->onCall($this->watchCall(...));

        return $this;
    }

    public function stop(): self
    {
        $this->finishedAt ??= self::now();

        return $this;
    }

    public function isRecording(): bool
    {
        return $this->finishedAt === null;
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
        return ($this->finishedAt ?? self::now()) - $this->startedAt;
    }

    /** @return list<RequestSample> */
    public function requests(?string $method = null): array
    {
        $method = $method === null ? null : strtoupper($method);

        return array_values(array_filter($this->requests, fn (RequestSample $sample) => $method === null || $sample->method === $method));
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
        $lines = [sprintf('Ran for %.2f s', $this->elapsed()), ''];

        $methods = array_values(array_unique(array_map(fn (RequestSample $sample) => $sample->method, $this->requests)));
        sort($methods);
        if ($methods !== []) {
            $lines[] = sprintf('%-10s %6s  %-28s %s', 'Requests', 'Sent', 'Responses', self::timingHeader());
            foreach ($methods as $method) {
                $statuses = [];
                foreach ($this->statuses($method) as $status => $count) {
                    $statuses[] = "{$count}x{$status}";
                }
                $lines[] = sprintf('%-10s %6d  %-28s %s', $method, count($this->requests($method)), implode(' ', $statuses), self::timingColumns($this->responseTime($method)));
            }
            $lines[] = '';
        }

        $calls = $this->calls();
        if ($calls !== []) {
            $outcomes = [];
            foreach ($this->outcomes() as $outcome => $count) {
                $outcomes[] = "{$outcome} {$count}";
            }
            $lines[] = sprintf('Calls: %d made, %d answered (%.1f%%), %.2f per second', count($calls), $this->answeredCalls(), 100 * $this->answeredCalls() / count($calls), $this->perSecond(count($calls)));
            $lines[] = 'Outcomes: '.implode(', ', $outcomes);
            $lines[] = sprintf('%-16s %s', '', self::timingHeader());
            $lines[] = sprintf('%-16s %s', 'Time to ringing', self::timingColumns($this->timeToRinging()));
            $lines[] = sprintf('%-16s %s', 'Time to answer', self::timingColumns($this->timeToAnswer()));
            $lines[] = sprintf('%-16s %s', 'Talk time', self::timingColumns($this->talkTime()));
            $lines[] = '';
        }

        if ($this->incomingCalls() !== []) {
            $lines[] = sprintf('Incoming calls: %d', count($this->incomingCalls()));
            $lines[] = '';
        }

        if ($this->iterations !== []) {
            $lines[] = sprintf('Iterations: %d run, %d failed, %.2f per second', count($this->iterations), count($this->errors), $this->perSecond(count($this->iterations)));
            $lines[] = sprintf('%-16s %s', '', self::timingHeader());
            $lines[] = sprintf('%-16s %s', 'Iteration time', self::timingColumns($this->iterationTime()));
            foreach (array_slice(array_count_values(array_map(fn (Throwable $error) => $error->getMessage(), $this->errors)), 0, 5, true) as $message => $count) {
                $lines[] = "  {$count}x {$message}";
            }
        }

        return rtrim(implode("\n", $lines))."\n";
    }

    public function toCsv(): string
    {
        $rows = [['type', 'name', 'result', 'started_ms', 'duration_ms', 'first_response_ms', 'answered_ms', 'local']];
        foreach ($this->requests as $sample) {
            $rows[] = ['request', $sample->method, (string) $sample->status, self::milliseconds($sample->startedAt), self::milliseconds($sample->seconds), self::milliseconds($sample->firstResponseAfter), '', $sample->generatedLocally ? '1' : '0'];
        }
        foreach ($this->allCalls() as $sample) {
            $rows[] = ['call', $sample->incoming ? 'incoming' : 'outgoing', $sample->outcome->value, self::milliseconds($sample->startedAt), self::milliseconds($sample->seconds), self::milliseconds($sample->ringingAfter), self::milliseconds($sample->answeredAfter), '0'];
        }

        return implode('', array_map(fn (array $row) => implode(',', $row)."\n", $rows));
    }

    public function saveCsv(string $path): void
    {
        if (file_put_contents($path, $this->toCsv()) === false) {
            throw new RuntimeException("Cannot write statistics to {$path}");
        }
    }

    public function __toString(): string
    {
        return $this->report();
    }

    private function watchTransaction(ClientTransaction $transaction): void
    {
        if (! $this->isRecording()) {
            return;
        }

        $started = self::now();
        $firstResponse = null;
        $transaction->onProvisional(function () use (&$firstResponse, $started): void {
            $firstResponse ??= self::now() - $started;
        });
        $transaction->onFinal(function (Response $response) use (&$firstResponse, $started, $transaction): void {
            $seconds = self::now() - $started;
            $this->requests[] = new RequestSample(
                $transaction->request->method,
                $response->status,
                $started - $this->startedAt,
                $seconds,
                $firstResponse ?? $seconds,
                $transaction->failedLocally(),
            );
        });
    }

    private function watchCall(Call $call): void
    {
        if (! $this->isRecording()) {
            return;
        }

        $timer = new CallTimer($call, self::now());
        $this->callTimers[] = $timer;
        $call->onRinging(function () use ($timer): void {
            $timer->ringingAt ??= self::now();
        });
        $call->onAnswered(function () use ($timer): void {
            $timer->answeredAt ??= self::now();
        });
        $call->onEnded(function () use ($timer): void {
            $timer->endedAt ??= self::now();
        });
    }

    /** @return list<CallSample> */
    private function allCalls(): array
    {
        $now = $this->finishedAt ?? self::now();

        return array_values(array_filter(array_map(fn (CallTimer $timer) => $timer->sample($this->startedAt, $now), $this->callTimers)));
    }

    private static function timingHeader(): string
    {
        return sprintf('%8s %8s %8s %8s %8s  (ms)', 'min', 'avg', 'p50', 'p95', 'max');
    }

    private static function timingColumns(Timing $timing): string
    {
        $values = [$timing->min(), $timing->average(), $timing->median(), $timing->percentile(95), $timing->max()];

        return implode(' ', array_map(fn (?float $value) => sprintf('%8s', self::milliseconds($value, '-')), $values));
    }

    private static function milliseconds(?float $seconds, string $missing = ''): string
    {
        return $seconds === null ? $missing : number_format($seconds * 1000, 1, '.', '');
    }

    private static function now(): float
    {
        return hrtime(true) / 1e9;
    }
}
