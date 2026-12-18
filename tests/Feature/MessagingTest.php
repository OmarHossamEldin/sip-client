<?php

use Reneknox\Sip\Message\Enums\Method;
use Reneknox\Sip\Messaging\IncomingMessage;

it('pings the registrar with OPTIONS', function () {
    [$client, $pbx] = clientWithPbx();

    expect($client->ping()->status)->toBe(200)
        ->and((string) $pbx->receivedRequests('OPTIONS')[0]->uri)->toBe('sip:10.0.0.1');
});

it('sends a text message (RFC 3428)', function () {
    [$client, $pbx] = clientWithPbx();

    expect($client->sendMessage('1002', 'Hello there'))->toBeTrue();

    $message = $pbx->receivedRequests('MESSAGE')[1];

    expect((string) $message->uri)->toBe('sip:1002@10.0.0.1')
        ->and($message->body)->toBe('Hello there')
        ->and($message->contentType())->toBe('text/plain')
        ->and($message->hasHeader('Contact'))->toBeFalse();
});

it('sends any request with custom headers', function () {
    [$client, $pbx] = clientWithPbx(fn ($pbx) => $pbx->challenges = false);

    $exchange = $client->request(Method::OPTIONS, '1002', ['Accept' => 'text/plain', 'X-Trace' => ['a', 'b']], 'ping', 'text/plain');

    expect($exchange->succeeded())->toBeTrue()
        ->and($exchange->request->header('Accept'))->toBe('text/plain')
        ->and($pbx->receivedRequests()[0]->headerValues('X-Trace'))->toBe(['a', 'b'])
        ->and($pbx->receivedRequests()[0]->body)->toBe('ping');
});

it('receives text messages', function () {
    [$client, $pbx, $transport] = clientWithPbx();
    $received = [];
    $client->onMessage(function (IncomingMessage $message) use (&$received) {
        $received[] = $message;
    });

    $pbx->outOfDialog('MESSAGE', [], 'hi 1001', 'text/plain');
    settle(0.005);

    expect($transport->sentStatuses())->toBe([200])
        ->and($received[0]->body)->toBe('hi 1001')
        ->and($received[0]->contentType)->toBe('text/plain')
        ->and($received[0]->sender())->toBe('2000');
});

it('answers OPTIONS with what it supports', function () {
    [, $pbx, $transport] = clientWithPbx();

    $pbx->outOfDialog('OPTIONS');
    settle(0.005);
    $response = $transport->sentResponses()[0];

    expect($response->status)->toBe(200)
        ->and($response->headerValues('Allow'))->toBe(['ACK', 'INVITE', 'CANCEL', 'BYE', 'OPTIONS', 'MESSAGE', 'INFO', 'NOTIFY', 'UPDATE', 'PRACK'])
        ->and($response->header('Accept'))->toBe('application/sdp')
        ->and($response->header('Supported'))->toBe('100rel')
        ->and($response->header('Server'))->toBe('reneknox/sip-client');
});

it('answers unknown methods with 501, unsupported methods with 405 and unknown extensions with 420', function () {
    [, $pbx, $transport] = clientWithPbx();

    $pbx->outOfDialog('FOO');
    $pbx->outOfDialog('REFER');
    $pbx->outOfDialog('MESSAGE', ['Require' => 'timer, 100rel']);
    settle(0.005);
    [$unknown, $refer, $require] = $transport->sentResponses();

    expect($unknown->status)->toBe(501)
        ->and($refer->status)->toBe(405)
        ->and($refer->headerValues('Allow'))->toContain('INVITE')
        ->and($require->status)->toBe(420)
        ->and($require->header('Unsupported'))->toBe('timer');
});

it('answers in-dialog requests for unknown dialogs with 481', function (string $method) {
    [, $pbx, $transport] = clientWithPbx();

    $pbx->outOfDialog($method, ['To' => '<sip:1001@10.0.0.1>;tag=gone']);
    settle(0.005);

    expect($transport->sentStatuses())->toBe($method === 'INVITE' ? [100, 481] : [481]);
})->with(['BYE', 'INFO', 'UPDATE', 'NOTIFY', 'PRACK', 'INVITE']);

it('reports errors from listeners instead of crashing', function () {
    [$client, $pbx] = clientWithPbx();
    $errors = [];
    $client->onError(function (Throwable $error) use (&$errors) {
        $errors[] = $error->getMessage();
    });
    $client->onMessage(fn () => throw new RuntimeException('listener broke'));

    $pbx->outOfDialog('MESSAGE', [], 'x', 'text/plain');
    settle(0.005);

    expect($errors)->toBe(['listener broke']);
});

it('traces every message', function () {
    [$client] = clientWithPbx(fn ($pbx) => $pbx->challenges = false);
    $lines = [];
    $client->onTrace(function (string $direction, string $data) use (&$lines) {
        $lines[] = $direction.' '.strtok($data, "\r");
    });

    $client->ping();

    expect($lines)->toBe(['out OPTIONS sip:10.0.0.1 SIP/2.0', 'in SIP/2.0 200 OK']);
});
