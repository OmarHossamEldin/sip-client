<?php

use Reneknox\Sip\Message\Headers;
use Reneknox\Sip\Message\Parser;
use Reneknox\Sip\Message\Request;
use Reneknox\Sip\Message\Response;
use Reneknox\Sip\Message\Uri;
use Reneknox\Sip\Transaction\Enums\TransactionState;
use Reneknox\Sip\Transaction\InviteServerTransaction;
use Reneknox\Sip\Transaction\NonInviteServerTransaction;
use Reneknox\Sip\Transaction\ServerTransaction;

function incoming(string $method): Request
{
    return new Request($method, Uri::parse('sip:1001@192.0.2.10:5062'), Headers::from([
        'Via' => 'SIP/2.0/UDP 10.0.0.1:5060;branch=z9hG4bKpbx',
        'From' => '<sip:2000@pbx>;tag=caller',
        'To' => '<sip:1001@pbx>',
        'Call-ID' => 'in-1',
        'CSeq' => "1 {$method}",
    ]));
}

it('resends a failure until the ACK arrives, then absorbs ACK retransmissions (Timers G, H, I)', function () {
    $sent = [];
    $transaction = new InviteServerTransaction(incoming('INVITE'), function (string $data) use (&$sent) {
        $sent[] = Parser::parse($data)->status;
    }, fastTimers());

    $transaction->respondWith(486, 'me');
    settle(0.035);
    $resent = count($sent);
    $transaction->receiveRetransmission(incoming('ACK'));
    settle(0.05);

    expect($resent)->toBeGreaterThan(1)
        ->and(count($sent))->toBe($resent)
        ->and($transaction->isTerminated())->toBeTrue();
});

it('reports a missing ACK when Timer H fires', function () {
    $timedOut = false;
    $transaction = new InviteServerTransaction(incoming('INVITE'), fn () => null, fastTimers());
    $transaction->onAcknowledgementTimeout(function () use (&$timedOut) {
        $timedOut = true;
    });

    $transaction->respondWith(486, 'me');
    settle(0.7);

    expect($timedOut)->toBeTrue()->and($transaction->isTerminated())->toBeTrue();
});

it('answers a retransmitted INVITE with the last response', function () {
    $sent = [];
    $transaction = new InviteServerTransaction(incoming('INVITE'), function (string $data) use (&$sent) {
        $sent[] = Parser::parse($data)->status;
    }, fastTimers());

    $transaction->respondWith(180, 'me');
    $transaction->receiveRetransmission(incoming('INVITE'));

    expect($sent)->toBe([180, 180]);
});

it('leaves 2xx retransmission to the call and stops responding after it (RFC 6026)', function () {
    $sent = [];
    $transaction = new InviteServerTransaction(incoming('INVITE'), function (string $data) use (&$sent) {
        $sent[] = Parser::parse($data)->status;
    }, fastTimers());

    $transaction->respondWith(200, 'me');
    $transaction->respondWith(486, 'me');
    settle(0.05);

    expect($sent)->toBe([200])->and($transaction->state())->toBe(TransactionState::Accepted);
});

it('answers non-INVITE retransmissions with the stored response (Timer J)', function () {
    $sent = [];
    $transaction = new NonInviteServerTransaction(incoming('OPTIONS'), function (string $data) use (&$sent) {
        $sent[] = Parser::parse($data)->status;
    }, fastTimers());

    $transaction->receiveRetransmission(incoming('OPTIONS'));
    $transaction->respondWith(200, 'me');
    $transaction->receiveRetransmission(incoming('OPTIONS'));
    $transaction->respondWith(500, 'me');

    expect($sent)->toBe([200, 200])
        ->and($transaction->hasFinalResponse())->toBeTrue()
        ->and($transaction->lastResponse()?->status)->toBe(200);

    settle(0.7);

    expect($transaction->isTerminated())->toBeTrue();
});

it('matches requests by branch, sent-by and method, with ACK matching its INVITE', function () {
    expect(ServerTransaction::keyFor(incoming('ACK')))->toBe(ServerTransaction::keyFor(incoming('INVITE')))
        ->and(ServerTransaction::keyFor(incoming('CANCEL')))->not->toBe(ServerTransaction::keyFor(incoming('INVITE')));
});

it('creates responses with the given To tag', function () {
    $transaction = new NonInviteServerTransaction(incoming('OPTIONS'), fn () => null, fastTimers());

    expect($transaction->respondWith(200, 'mine'))->toBeInstanceOf(Response::class)
        ->and($transaction->lastResponse()->toTag())->toBe('mine');
});
