<?php

namespace Reneknox\Sip\Testing;

use RuntimeException;

/**
 * Exports every request and call sample as CSV, one row each.
 */
final class StatisticsCsv
{
    private const HEADER = ['type', 'name', 'result', 'started_ms', 'duration_ms', 'first_response_ms', 'answered_ms', 'local'];

    public function __construct(private readonly Statistics $statistics) {}

    public function render(): string
    {
        $rows = [self::HEADER];
        foreach ($this->statistics->requests() as $sample) {
            $rows[] = ['request', $sample->method, (string) $sample->status, Clock::milliseconds($sample->startedAt), Clock::milliseconds($sample->seconds), Clock::milliseconds($sample->firstResponseAfter), '', $sample->generatedLocally ? '1' : '0'];
        }
        foreach ($this->statistics->allCalls() as $sample) {
            $rows[] = ['call', $sample->incoming ? 'incoming' : 'outgoing', $sample->outcome->value, Clock::milliseconds($sample->startedAt), Clock::milliseconds($sample->seconds), Clock::milliseconds($sample->ringingAfter), Clock::milliseconds($sample->answeredAfter), '0'];
        }

        return implode('', array_map(fn (array $row) => implode(',', $row)."\n", $rows));
    }

    public function save(string $path): void
    {
        if (file_put_contents($path, $this->render()) === false) {
            throw new RuntimeException("Cannot write statistics to {$path}");
        }
    }
}
