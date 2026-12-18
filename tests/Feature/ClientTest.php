<?php

use Amp\TimeoutCancellation;
use Reneknox\Sip\Account\Account;
use Reneknox\Sip\Call\Enums\CallOutcome;
use Reneknox\Sip\Client\Client;
use Reneknox\Sip\Transaction\Timers;
use Revolt\EventLoop;
use Tests\Support\FakeTransport;
use Tests\Support\ScriptedPbx;

it('connects with named arguments', function () {
    $transport = new FakeTransport;
    new ScriptedPbx($transport);

    $client = Client::connect(host: ScriptedPbx::HOST, username: '1001', password: 'secret', displayName: 'Front Desk', transport: $transport, timers: fastTimers());
    $client->register();

    expect($client->account()->displayName)->toBe('Front Desk')
        ->and($client->registration()->isRegistered())->toBeTrue()
        ->and($transport->sentRequests('REGISTER')[0]->header('From'))->toStartWith('"Front Desk" <sip:1001@10.0.0.1>;tag=');
});

it('builds a client from an account', function () {
    $transport = new FakeTransport;
    new ScriptedPbx($transport);
    $client = new Client(new Account(ScriptedPbx::HOST, '1001', 'secret'), $transport, fastTimers());

    expect($client->ring('1002@10.0.0.1'))->toBe(CallOutcome::Completed);
});

it('keeps track of calls until they end', function () {
    [$client] = clientWithPbx(fn ($pbx) => $pbx->finalStatus = null);

    $call = $client->call('1002', ringFor: 0.05);

    expect($client->calls())->toBe([$call]);

    $call->waitUntilEnded();
    settle();

    expect($client->calls())->toBe([]);
});

it('hangs up, unsubscribes, unregisters and closes the transport on close', function () {
    [$client, $pbx, $transport] = clientWithPbx();
    $client->register();
    $client->subscribe('1002', 'presence');
    $call = $client->call('1002');
    $call->waitForAnswer();

    $client->close();

    expect($call->outcome())->toBe(CallOutcome::Completed)
        ->and(array_slice($pbx->receivedMethods(), -3))->toBe(['BYE', 'SUBSCRIBE', 'REGISTER'])
        ->and(array_slice($pbx->receivedRequests('REGISTER'), -1)[0]->header('Expires'))->toBe('0')
        ->and($transport->closed)->toBeTrue();
});

it('listens until it is closed', function () {
    [$client] = clientWithPbx();
    EventLoop::delay(0.02, fn () => $client->close());

    $client->listen(new TimeoutCancellation(1));

    expect(true)->toBeTrue();
});

it('does nothing when closed twice', function () {
    [$client, , $transport] = clientWithPbx();

    $client->close();
    $client->close();

    expect($transport->closed)->toBeTrue();
});

it('uses the default RFC timers', function () {
    $timers = new Timers;

    expect([$timers->t1, $timers->t2, $timers->t4, $timers->transactionTimeout()])->toBe([0.5, 4.0, 5.0, 32.0]);
});
