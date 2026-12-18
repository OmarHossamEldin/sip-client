<?php

use Reneknox\Sip\Message\Response;
use Reneknox\Sip\Transaction\InviteClientTransaction;
use Reneknox\Sip\Transaction\InviteServerTransaction;
use Reneknox\Sip\Transaction\NonInviteClientTransaction;
use Reneknox\Sip\Transaction\NonInviteServerTransaction;
use Reneknox\Sip\Transaction\TransactionLayer;
use Reneknox\Sip\Transport\Enums\Protocol;
use Tests\Support\FakeTransport;

it('never retransmits requests over a reliable transport (RFC 3261 17.1.1.2)', function () {
    $sent = 0;
    $count = function () use (&$sent) {
        $sent++;
    };

    (new InviteClientTransaction(outgoing('INVITE'), $count, fastTimers(), reliable: true))->start();
    (new NonInviteClientTransaction(outgoing('OPTIONS'), $count, fastTimers(), reliable: true))->start();
    settle(0.2);

    expect($sent)->toBe(2);
});

it('still times out over a reliable transport', function () {
    $transaction = new NonInviteClientTransaction(outgoing('OPTIONS'), fn () => null, fastTimers(), reliable: true);
    $transaction->start();

    expect($transaction->awaitFinal()->status)->toBe(408);
});

it('finishes client transactions at once instead of waiting for retransmissions (Timers D and K)', function () {
    $invite = new InviteClientTransaction(outgoing('INVITE'), fn () => null, fastTimers(), reliable: true);
    $options = new NonInviteClientTransaction(outgoing('OPTIONS'), fn () => null, fastTimers(), reliable: true);
    $invite->start();
    $options->start();
    $invite->receive(Response::for(outgoing('INVITE'), 486, 't'));
    $options->receive(Response::for(outgoing('OPTIONS'), 200, 't'));
    settle(0.005);

    expect($invite->isTerminated())->toBeTrue()->and($options->isTerminated())->toBeTrue();
});

it('does not resend failure responses and finishes server transactions at once (Timers G, I and J)', function () {
    $sent = 0;
    $invite = new InviteServerTransaction(incoming('INVITE'), function () use (&$sent) {
        $sent++;
    }, fastTimers(), reliable: true);
    $options = new NonInviteServerTransaction(incoming('OPTIONS'), fn () => null, fastTimers(), reliable: true);

    $invite->respondWith(486, 'me');
    settle(0.05);
    $invite->receiveRetransmission(incoming('ACK'));
    $options->respondWith(200, 'me');
    settle(0.005);

    expect($sent)->toBe(1)
        ->and($invite->isTerminated())->toBeTrue()
        ->and($options->isTerminated())->toBeTrue();
});

it('answers over the connection the request arrived on, whatever its Via says (RFC 3261 18.2.2)', function () {
    $transport = new FakeTransport;
    $transport->protocol = Protocol::Tcp;
    $layer = new TransactionLayer($transport, fastTimers());
    $layer->onRequest(fn ($request, $transaction) => $transaction?->respondWith(200, 'me'));

    $transport->deliver(incoming('OPTIONS')->withHeader('Via', 'SIP/2.0/TCP pbx.example.com:5060;branch=z9hG4bKtcp'), '172.20.0.1', 41000);

    expect($transport->sent[0]['host'])->toBe('172.20.0.1')
        ->and($transport->sent[0]['port'])->toBe(41000)
        ->and($transport->sentResponses()[0]->via()->parameters)->not->toHaveKey('rport');
});
