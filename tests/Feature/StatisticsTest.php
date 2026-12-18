<?php

use Reneknox\Sip\Call\Call;
use Reneknox\Sip\Call\Enums\CallOutcome;
use Reneknox\Sip\Testing\Statistics;

it('times every request and counts its responses', function () {
    [$client] = clientWithPbx();
    $statistics = Statistics::watching($client);

    $client->register();
    $client->ping();

    expect($statistics->statuses('REGISTER'))->toBe([200 => 1, 401 => 1])
        ->and($statistics->statuses('options'))->toBe([200 => 1])
        ->and($statistics->requests())->toHaveCount(3)
        ->and($statistics->responseTime('REGISTER')->count())->toBe(2)
        ->and($statistics->requests('REGISTER')[1]->succeeded())->toBeTrue();
});

it('times each stage of a call and counts outcomes', function () {
    [$client, $pbx] = clientWithPbx(fn ($pbx) => $pbx->answerAfter = 0.02);
    $statistics = Statistics::watching($client);

    $client->call('1002', onAnswered: fn (Call $call) => $call->hangUp())->waitUntilEnded();
    $pbx->finalStatus = 486;
    $client->call('1003')->waitUntilEnded();

    $answered = $statistics->calls()[0];

    expect($statistics->outcomes())->toBe([CallOutcome::Completed->value => 1, CallOutcome::Busy->value => 1])
        ->and($statistics->answeredCalls())->toBe(1)
        ->and($answered->ringingAfter)->toBeLessThan($answered->answeredAfter)
        ->and($answered->answeredAfter)->toBeGreaterThanOrEqual(0.02)
        ->and($statistics->timeToRinging()->count())->toBe(2)
        ->and($statistics->timeToAnswer()->count())->toBe(1)
        ->and($statistics->talkTime()->count())->toBe(1);
});

it('records calls it receives separately', function () {
    [$client, $pbx] = clientWithPbx();
    $statistics = Statistics::watching($client);
    $client->onIncomingCall(fn (Call $call) => $call->reject());

    $pbx->call();
    settle(0.05);

    expect($statistics->incomingCalls())->toHaveCount(1)->and($statistics->calls())->toBe([]);
});

it('stops recording new work once stopped', function () {
    [$client] = clientWithPbx();
    $statistics = Statistics::watching($client)->stop();

    $client->ping();

    expect($statistics->requests())->toBe([])->and($statistics->isRecording())->toBeFalse();
});

it('writes a readable report and a CSV file', function () {
    [$client] = clientWithPbx();
    $statistics = Statistics::watching($client);
    $client->register();
    $client->ring('1002', 0.5);
    $statistics->recordIteration(0.1, new RuntimeException('boom'));
    $statistics->stop();

    $path = tempnam(sys_get_temp_dir(), 'stats');
    $statistics->saveCsv($path);
    $csv = file($path, FILE_IGNORE_NEW_LINES);

    expect($statistics->report())
        ->toContain('REGISTER')
        ->toContain('1x200 1x401')
        ->toContain('Calls: 1 made, 1 answered (100.0%)')
        ->toContain('Time to answer')
        ->toContain('Iterations: 1 run, 1 failed')
        ->toContain('1x boom')
        ->and((string) $statistics)->toBe($statistics->report())
        ->and($csv[0])->toBe('type,name,result,started_ms,duration_ms,first_response_ms,answered_ms,local')
        ->and(count(array_filter($csv, fn ($line) => str_starts_with($line, 'call,outgoing,completed,'))))->toBe(1)
        ->and(count(array_filter($csv, fn ($line) => str_starts_with($line, 'request,REGISTER,'))))->toBe(2);
});
