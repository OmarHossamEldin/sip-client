<?php

use Reneknox\Sip\Message\Request;
use Reneknox\Sip\Message\Response;
use Reneknox\Sip\Transaction\ServerTransaction;
use Reneknox\Sip\Transaction\TransactionLayer;
use Tests\Support\FakeTransport;

it('sends client requests to the given address and routes responses back by branch', function () {
    $transport = new FakeTransport;
    $layer = new TransactionLayer($transport, fastTimers());

    $transaction = $layer->startClientTransaction(outgoing('OPTIONS'), '10.0.0.1', 5060);
    $transport->deliver(Response::for(outgoing('OPTIONS'), 200, 't'));

    expect($transport->sent[0]['host'])->toBe('10.0.0.1')
        ->and($transport->sent[0]['port'])->toBe(5060)
        ->and($transaction->awaitFinal()->status)->toBe(200);
});

it('fails the transaction when the transport throws', function () {
    $transport = new FakeTransport;
    $transport->unreachable = true;

    $transaction = (new TransactionLayer($transport, fastTimers()))->startClientTransaction(outgoing('OPTIONS'), '10.0.0.1', 5060);

    expect($transaction->awaitFinal()->status)->toBe(503)->and($transaction->failedLocally())->toBeTrue();
});

it('stamps received and rport on incoming requests and answers to that address (RFC 3581)', function () {
    $transport = new FakeTransport;
    $layer = new TransactionLayer($transport, fastTimers());
    $layer->onRequest(function (Request $request, ?ServerTransaction $transaction) {
        $transaction?->respondWith(200, 'me');
    });

    $transport->deliver((string) incoming('OPTIONS')->withHeader('Via', 'SIP/2.0/UDP 10.0.0.1:5060;rport;branch=z9hG4bKpbx'), '172.20.0.1', 40000);

    expect($transport->sent[0]['host'])->toBe('172.20.0.1')
        ->and($transport->sent[0]['port'])->toBe(40000)
        ->and($transport->sentResponses()[0]->via()->parameters)->toMatchArray(['received' => '172.20.0.1', 'rport' => '40000']);
});

it('sends 100 Trying for an INVITE straight away', function () {
    $transport = new FakeTransport;
    (new TransactionLayer($transport, fastTimers()))->onRequest(fn () => null);

    $transport->deliver(incoming('INVITE'));

    expect($transport->sentStatuses())->toBe([100]);
});

it('absorbs request retransmissions instead of passing them up twice', function () {
    $transport = new FakeTransport;
    $layer = new TransactionLayer($transport, fastTimers());
    $seen = 0;
    $layer->onRequest(function (Request $request, ?ServerTransaction $transaction) use (&$seen) {
        $seen++;
        $transaction?->respondWith(200, 'me');
    });

    $transport->deliver(incoming('MESSAGE'));
    $transport->deliver(incoming('MESSAGE'));

    expect($seen)->toBe(1)->and($transport->sentStatuses())->toBe([200, 200]);
});

it('passes an ACK for a 2xx up without a transaction', function () {
    $transport = new FakeTransport;
    $layer = new TransactionLayer($transport, fastTimers());
    $received = [];
    $layer->onRequest(function (Request $request, ?ServerTransaction $transaction) use (&$received) {
        $received[] = [$request->method, $transaction];
    });

    $transport->deliver(incoming('ACK'));

    expect($received)->toBe([['ACK', null]]);
});

it('passes responses that match no transaction to the stray handler', function () {
    $transport = new FakeTransport;
    $layer = new TransactionLayer($transport, fastTimers());
    $stray = [];
    $layer->onStrayResponse(function (Response $response) use (&$stray) {
        $stray[] = $response->status;
    });

    $transport->deliver(Response::for(outgoing('INVITE'), 200, 't'));

    expect($stray)->toBe([200]);
});

it('drops garbage and messages without the identity headers', function () {
    $transport = new FakeTransport;
    $layer = new TransactionLayer($transport, fastTimers());
    $seen = 0;
    $layer->onRequest(function () use (&$seen) {
        $seen++;
    });

    $transport->deliver('not sip at all');
    $transport->deliver("OPTIONS sip:1001@192.0.2.10 SIP/2.0\r\nCall-ID: x\r\n\r\n");

    expect($seen)->toBe(0)->and($transport->sent)->toBe([]);
});

it('finds the INVITE server transaction a CANCEL refers to', function () {
    $transport = new FakeTransport;
    $layer = new TransactionLayer($transport, fastTimers());
    $layer->onRequest(fn () => null);
    $transport->deliver(incoming('INVITE'));

    expect($layer->findInviteServerTransaction(incoming('CANCEL')))->not->toBeNull()
        ->and($layer->findInviteServerTransaction(incoming('CANCEL')->withHeader('Via', 'SIP/2.0/UDP 10.0.0.1:5060;branch=z9hG4bKother')))->toBeNull();
});

it('reports every message sent and received to trace listeners', function () {
    $transport = new FakeTransport;
    $layer = new TransactionLayer($transport, fastTimers());
    $trace = [];
    $layer->onTrace(function (string $direction, string $data) use (&$trace) {
        $trace[] = $direction.' '.strtok($data, "\r");
    });

    $layer->startClientTransaction(outgoing('OPTIONS'), '10.0.0.1', 5060);
    $transport->deliver(Response::for(outgoing('OPTIONS'), 200, 't'));

    expect($trace)->toBe(['out OPTIONS sip:1002@pbx SIP/2.0', 'in SIP/2.0 200 OK']);
});
