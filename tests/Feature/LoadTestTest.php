<?php

use Amp\DeferredCancellation;
use Reneknox\Sip\Call\Enums\CallOutcome;
use Reneknox\Sip\Client\Client;
use Reneknox\Sip\Testing\LoadTest;
use Revolt\EventLoop;

it('places a batch of calls and hangs each up after the hold time', function () {
    [$client, $pbx] = clientWithPbx();

    $statistics = (new LoadTest($client, total: 6, concurrency: 3))->calls('1002', holdFor: 0.02);

    expect($statistics->calls())->toHaveCount(6)
        ->and($statistics->outcomes())->toBe([CallOutcome::Completed->value => 6])
        ->and($statistics->talkTime()->min())->toBeGreaterThanOrEqual(0.02)
        ->and($pbx->receivedRequests('BYE'))->toHaveCount(6)
        ->and($statistics->iterations())->toBe(6)
        ->and($statistics->isRecording())->toBeFalse();
});

it('keeps no more than the allowed number running at once', function () {
    [$client] = clientWithPbx();
    $running = 0;
    $peak = 0;

    (new LoadTest($client, total: 10, concurrency: 4))->run(function () use (&$running, &$peak) {
        $peak = max($peak, ++$running);
        settle(0.01);
        $running--;
    });

    expect($peak)->toBe(4);
});

it('starts work at the requested rate', function () {
    [$client] = clientWithPbx();
    $starts = [];

    (new LoadTest($client, total: 5, rate: 50, concurrency: 5))->run(function () use (&$starts) {
        $starts[] = hrtime(true) / 1e9;
    });

    expect($starts[4] - $starts[0])->toBeGreaterThanOrEqual(0.075);
});

it('counts failures without stopping', function () {
    [$client] = clientWithPbx();

    $statistics = (new LoadTest($client, total: 4))->run(function (Client $client, int $number) {
        if ($number % 2 === 0) {
            throw new RuntimeException('even');
        }
    });

    expect($statistics->iterations())->toBe(4)->and($statistics->errors())->toHaveCount(2);
});

it('stops starting new work when cancelled', function () {
    [$client] = clientWithPbx();
    $cancellation = new DeferredCancellation;
    EventLoop::delay(0.05, fn () => $cancellation->cancel());

    $statistics = (new LoadTest($client, total: 100, rate: 100))->run(fn () => null, $cancellation->getCancellation());

    expect($statistics->iterations())->toBeGreaterThan(0)->toBeLessThan(20);
});

it('pings and sends messages in bulk, choosing targets in turn', function () {
    [$client, $pbx] = clientWithPbx(fn ($pbx) => $pbx->challenges = false);

    $pings = (new LoadTest($client, total: 3))->pings();
    $messages = (new LoadTest($client, total: 4))->messages(['1002', '1003'], 'hi');

    expect($pings->statuses('OPTIONS'))->toBe([200 => 3])
        ->and($messages->statuses('MESSAGE'))->toBe([202 => 4])
        ->and(array_map(fn ($request) => $request->uri->user, $pbx->receivedRequests('MESSAGE')))->toBe(['1002', '1003', '1002', '1003']);
});

it('refuses impossible settings', function () {
    [$client] = clientWithPbx();

    new LoadTest($client, total: 0);
})->throws(InvalidArgumentException::class);
