<?php

use Tests\Support\FakeTransport;
use Tests\Support\ScriptedPbx;

it('sends a hand-written request with placeholders and returns the reply', function () {
    [$client, $pbx, $transport] = clientWithPbx(fn ($pbx) => $pbx->challenges = false);

    $exchange = $client->sendRaw(<<<'SIP'
        OPTIONS sip:[remote_ip] SIP/2.0
        Via: SIP/2.0/[transport] [local_ip]:[local_port];branch=[branch]
        From: <sip:[username]@[domain]>;tag=[tag]
        To: <sip:[remote_ip]>
        Call-ID: [call_id]
        CSeq: 1 OPTIONS
        X-Test: hand made
        Content-Length: [len]
        SIP);

    $sent = $pbx->receivedRequests('OPTIONS')[0];

    expect($exchange->status())->toBe(200)
        ->and($exchange->gotReply())->toBeTrue()
        ->and($exchange->finalResponse()?->status)->toBe(200)
        ->and($sent->header('X-Test'))->toBe('hand made')
        ->and((string) $sent->via())->toStartWith('SIP/2.0/UDP '.FakeTransport::LOCAL_HOST.':'.FakeTransport::LOCAL_PORT.';branch=z9hG4bK')
        ->and((string) $sent->from())->toStartWith('<sip:1001@'.ScriptedPbx::HOST.'>;tag=')
        ->and($transport->sent[0]['data'])->toBe($exchange->sent)
        ->and($transport->sent)->toHaveCount(1);
});

it('collects provisional and final responses', function () {
    [$client, $pbx] = clientWithPbx(fn ($pbx) => $pbx->on('OPTIONS', function ($request, $pbx) {
        $pbx->respond($request, 100);
        $pbx->respondLater(0.01, $request, 486);
    }));

    $exchange = $client->sendRaw("OPTIONS sip:pbx SIP/2.0\nVia: SIP/2.0/UDP [local_ip]:[local_port];branch=[branch]\nFrom: <sip:a@b>;tag=1\nTo: <sip:pbx>\nCall-ID: [call_id]\nCSeq: 1 OPTIONS\n");

    expect(array_map(fn ($response) => $response->status, $exchange->responses()))->toBe([100, 486])
        ->and($exchange->status())->toBe(486);
});

it('sends broken bytes untouched and waits out the time when nothing answers', function () {
    [$client, , $transport] = clientWithPbx();

    $started = microtime(true);
    $exchange = $client->sendRaw("NOT SIP AT ALL\x00\n", waitFor: 0.05, tidy: false);

    expect($transport->sent[0]['data'])->toBe("NOT SIP AT ALL\x00\n")
        ->and($exchange->gotReply())->toBeFalse()
        ->and($exchange->status())->toBeNull()
        ->and(microtime(true) - $started)->toBeGreaterThanOrEqual(0.04);
});

it('only keeps replies about its own Call-ID', function () {
    [$client, , $transport] = clientWithPbx();
    $transport->connectTo(function (string $data) use ($transport) {
        $transport->deliver("SIP/2.0 200 OK\r\nCall-ID: someone-else\r\n\r\n");
    });

    $exchange = $client->sendRaw("OPTIONS sip:pbx SIP/2.0\nCall-ID: mine\n", waitFor: 0.05);

    expect($exchange->received)->toBe([]);
});

it('can wait for every reply instead of stopping at the final one', function () {
    [$client, $pbx] = clientWithPbx(fn ($pbx) => $pbx->challenges = false);

    $exchange = $client->sendRaw("OPTIONS sip:pbx SIP/2.0\nVia: SIP/2.0/UDP [local_ip]:[local_port];branch=[branch]\nFrom: <sip:a@b>;tag=1\nTo: <sip:pbx>\nCall-ID: [call_id]\nCSeq: 1 OPTIONS\n", waitFor: 0.05, untilFinalResponse: false);

    expect($exchange->responses())->toHaveCount(1);
});

it('stops listening once done', function () {
    [$client, , $transport] = clientWithPbx();
    $transport->connectTo(fn () => null);
    $traced = 0;
    $client->onTrace(function () use (&$traced) {
        $traced++;
    });

    $client->sendRaw("OPTIONS sip:pbx SIP/2.0\nCall-ID: one\n", waitFor: 0.01);
    $before = $traced;
    $transport->deliver("SIP/2.0 200 OK\r\nCall-ID: one\r\n\r\n");

    expect($traced)->toBe($before + 1);
});
