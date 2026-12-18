<?php

use Reneknox\Sip\Call\Call;
use Reneknox\Sip\Call\Enums\CallOutcome;
use Reneknox\Sip\Client\Client;
use Reneknox\Sip\Registration\Enums\RegistrationStatus;
use Reneknox\Sip\Testing\LoadTest;
use Reneknox\Sip\Transport\Enums\Protocol;
use Reneknox\Sip\Transport\TlsOptions;

function livePbx(Protocol $protocol = Protocol::Udp): Client
{
    $host = getenv('SIP_TEST_HOST') ?: null;
    $username = getenv('SIP_TEST_USERNAME') ?: null;
    $password = getenv('SIP_TEST_PASSWORD') ?: null;

    if ($host === null || $username === null || $password === null) {
        test()->markTestSkipped('Set SIP_TEST_HOST, SIP_TEST_USERNAME and SIP_TEST_PASSWORD to run live PBX tests');
    }

    $enabled = array_map('trim', explode(',', strtolower(getenv('SIP_TEST_PROTOCOLS') ?: 'udp')));
    if (! in_array(strtolower($protocol->value), $enabled, true)) {
        test()->markTestSkipped("Add {$protocol->value} to SIP_TEST_PROTOCOLS to test it against the PBX");
    }

    return Client::connect(
        host: $host,
        username: $username,
        password: $password,
        protocol: $protocol,
        tls: new TlsOptions(verifyPeer: getenv('SIP_TEST_TLS_VERIFY') !== '0'),
    );
}

it('registers, lists the binding and unregisters', function (Protocol $protocol) {
    $client = livePbx($protocol);

    $registration = $client->register(expires: 120);
    $bindings = array_map(fn ($binding) => (string) $binding->uri, $client->bindings());
    $unregistered = $client->unregister();
    $client->close();

    expect($registration->status())->toBe(RegistrationStatus::Unregistered)
        ->and($bindings)->toContain((string) $client->userAgent()->localContact()->uri)
        ->and($unregistered)->toBeTrue();
})->with(['UDP' => [Protocol::Udp], 'TCP' => [Protocol::Tcp], 'TLS' => [Protocol::Tls]])->group('live');

it('pings the PBX with OPTIONS', function (Protocol $protocol) {
    $client = livePbx($protocol);

    expect($client->ping()->status)->toBe(200);

    $client->close();
})->with(['UDP' => [Protocol::Udp], 'TCP' => [Protocol::Tcp], 'TLS' => [Protocol::Tls]])->group('live');

it('acknowledges a failed call once and finishes quickly', function () {
    $client = livePbx();
    $sent = [];
    $client->onTrace(function (string $direction, string $data) use (&$sent) {
        if ($direction === 'out') {
            $sent[] = strtok($data, ' ');
        }
    });

    $started = microtime(true);
    $outcome = $client->call(getenv('SIP_TEST_TARGET') ?: (string) getenv('SIP_TEST_USERNAME'), ringFor: 5)->waitUntilEnded();
    $client->close();

    expect($outcome)->not->toBe(CallOutcome::Unreachable)
        ->and(microtime(true) - $started)->toBeLessThan(6)
        ->and(array_count_values($sent)['ACK'] ?? 0)->toBe(array_count_values($sent)['INVITE'] ?? 0);
})->group('live');

it('calls the echo test, sends DTMF, holds and hangs up', function () {
    $client = livePbx();
    $steps = [];

    $call = $client->call(getenv('SIP_TEST_ECHO') ?: '*43', ringFor: 5, onAnswered: function (Call $call) use (&$steps) {
        $steps[] = $call->sendDtmf('12') ? 'dtmf' : 'dtmf failed';
        $steps[] = $call->hold() ? 'held' : 'hold failed';
        $steps[] = $call->resume() ? 'resumed' : 'resume failed';
        $call->hangUp();
    });

    $outcome = $call->waitUntilEnded();
    settle(0.05);
    $client->close();

    expect($outcome)->toBe(CallOutcome::Completed)->and($steps)->toBe(['dtmf', 'held', 'resumed']);
})->group('live');

it('receives its own call while registered', function () {
    $client = livePbx();
    $client->register(expires: 120);
    $incoming = null;
    $client->onIncomingCall(function (Call $call) use (&$incoming) {
        $incoming = $call;
        $call->answer();
    });

    $outgoing = $client->call((string) getenv('SIP_TEST_USERNAME'), ringFor: 5, onAnswered: fn (Call $call) => $call->hangUp());
    $outcome = $outgoing->waitUntilEnded();
    settle(0.2);
    $client->close();

    expect($outcome)->toBe(CallOutcome::Completed)
        ->and($incoming)->not->toBeNull()
        ->and($incoming?->outcome())->toBe(CallOutcome::Completed);
})->group('live');

it('runs a short load test and measures it', function () {
    $client = livePbx();

    $statistics = (new LoadTest($client, total: 10, rate: 20, concurrency: 5))->pings();
    $client->close();

    expect($statistics->statuses('OPTIONS')[200] ?? 0)->toBe(10)
        ->and($statistics->errors())->toBe([])
        ->and($statistics->responseTime('OPTIONS')->percentile(95))->toBeLessThan(1.0);
})->group('live');

it('sends a hand-written request and gets a real reply', function () {
    $client = livePbx();

    $exchange = $client->sendRaw(<<<'SIP'
        OPTIONS sip:[remote_ip] SIP/2.0
        Via: SIP/2.0/[transport] [local_ip]:[local_port];rport;branch=[branch]
        Max-Forwards: 70
        From: <sip:[username]@[domain]>;tag=[tag]
        To: <sip:[remote_ip]>
        Call-ID: [call_id]
        CSeq: 1 OPTIONS
        Content-Length: [len]
        SIP);
    $client->close();

    expect($exchange->finalResponse())->not->toBeNull();
})->group('live');
