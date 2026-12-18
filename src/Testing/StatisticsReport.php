<?php

namespace Reneknox\Sip\Testing;

use Throwable;

/**
 * Renders Statistics as the plain-text summary printed after a load test.
 */
final class StatisticsReport
{
    public function __construct(private readonly Statistics $statistics) {}

    public function render(): string
    {
        $statistics = $this->statistics;
        $lines = [sprintf('Ran for %.2f s', $statistics->elapsed()), ''];

        $methods = array_values(array_unique(array_map(fn (RequestSample $sample) => $sample->method, $statistics->requests())));
        sort($methods);
        if ($methods !== []) {
            $lines[] = sprintf('%-10s %6s  %-28s %s', 'Requests', 'Sent', 'Responses', self::timingHeader());
            foreach ($methods as $method) {
                $statuses = [];
                foreach ($statistics->statuses($method) as $status => $count) {
                    $statuses[] = "{$count}x{$status}";
                }
                $lines[] = sprintf('%-10s %6d  %-28s %s', $method, count($statistics->requests($method)), implode(' ', $statuses), self::timingColumns($statistics->responseTime($method)));
            }
            $lines[] = '';
        }

        $calls = $statistics->calls();
        if ($calls !== []) {
            $outcomes = [];
            foreach ($statistics->outcomes() as $outcome => $count) {
                $outcomes[] = "{$outcome} {$count}";
            }
            $lines[] = sprintf('Calls: %d made, %d answered (%.1f%%), %.2f per second', count($calls), $statistics->answeredCalls(), 100 * $statistics->answeredCalls() / count($calls), $statistics->perSecond(count($calls)));
            $lines[] = 'Outcomes: '.implode(', ', $outcomes);
            $lines[] = sprintf('%-16s %s', '', self::timingHeader());
            $lines[] = sprintf('%-16s %s', 'Time to ringing', self::timingColumns($statistics->timeToRinging()));
            $lines[] = sprintf('%-16s %s', 'Time to answer', self::timingColumns($statistics->timeToAnswer()));
            $lines[] = sprintf('%-16s %s', 'Talk time', self::timingColumns($statistics->talkTime()));
            $lines[] = '';
        }

        if ($statistics->incomingCalls() !== []) {
            $lines[] = sprintf('Incoming calls: %d', count($statistics->incomingCalls()));
            $lines[] = '';
        }

        $iterations = $statistics->iterations();
        if ($iterations > 0) {
            $errors = $statistics->errors();
            $lines[] = sprintf('Iterations: %d run, %d failed, %.2f per second', $iterations, count($errors), $statistics->perSecond($iterations));
            $lines[] = sprintf('%-16s %s', '', self::timingHeader());
            $lines[] = sprintf('%-16s %s', 'Iteration time', self::timingColumns($statistics->iterationTime()));
            foreach (array_slice(array_count_values(array_map(fn (Throwable $error) => $error->getMessage(), $errors)), 0, 5, true) as $message => $count) {
                $lines[] = "  {$count}x {$message}";
            }
        }

        return rtrim(implode("\n", $lines))."\n";
    }

    private static function timingHeader(): string
    {
        return sprintf('%8s %8s %8s %8s %8s  (ms)', 'min', 'avg', 'p50', 'p95', 'max');
    }

    private static function timingColumns(Timing $timing): string
    {
        $values = [$timing->min(), $timing->average(), $timing->median(), $timing->percentile(95), $timing->max()];

        return implode(' ', array_map(fn (?float $value) => sprintf('%8s', Clock::milliseconds($value, '-')), $values));
    }
}
