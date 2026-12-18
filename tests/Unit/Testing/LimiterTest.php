<?php

use Reneknox\Sip\Testing\Limiter;

it('never runs more tasks at once than allowed', function () {
    $running = 0;
    $peak = 0;
    $tasks = array_fill(0, 8, function () use (&$running, &$peak) {
        $peak = max($peak, ++$running);
        settle(0.01);
        $running--;

        return 'done';
    });

    $results = Limiter::runAll($tasks, 3);

    expect($peak)->toBe(3)->and($results)->toBe(array_fill(0, 8, 'done'));
});

it('returns errors in place of results, by key', function () {
    $results = Limiter::runAll([
        'good' => fn () => 1,
        'bad' => fn () => throw new RuntimeException('nope'),
    ], 2);

    expect($results['good'])->toBe(1)
        ->and($results['bad'])->toBeInstanceOf(RuntimeException::class);
});

it('needs room for at least one task', function () {
    new Limiter(0);
})->throws(InvalidArgumentException::class);
