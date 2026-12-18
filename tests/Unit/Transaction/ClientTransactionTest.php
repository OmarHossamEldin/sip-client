<?php

use Reneknox\Sip\Message\Headers;
use Reneknox\Sip\Message\Parser;
use Reneknox\Sip\Message\Request;
use Reneknox\Sip\Message\Response;
use Reneknox\Sip\Message\Uri;
use Reneknox\Sip\Message\Via;
use Reneknox\Sip\Transaction\Enums\TransactionState;
use Reneknox\Sip\Transaction\InviteClientTransaction;
use Reneknox\Sip\Transaction\NonInviteClientTransaction;
use Reneknox\Sip\Transaction\Timers;

function outgoing(string $method): Request
{
    return new Request($method, Uri::parse('sip:1002@pbx'), Headers::from([
        'Via' => (string) Via::create('192.0.2.10', 5062, 'z9hG4bKtest'),
        'Max-Forwards' => '70',
        'From' => '<sip:1001@pbx>;tag=me',
        'To' => '<sip:1002@pbx>',
        'Call-ID' => 'c1',
        'CSeq' => "1 {$method}",
        'Route' => '<sip:edge;lr>',
        'Authorization' => 'Digest username="1001"',
    ]));
}

function recorder(array &$sent): Closure
{
    return function (string $data) use (&$sent): void {
        $sent[] = Parser::parse($data);
    };
}

function timedRecorder(array &$times): Closure
{
    return function () use (&$times): void {
        $times[] = microtime(true);
    };
}

/** @return list<float> */
function gapsBetween(array $times): array
{
    return array_map(fn (int $i) => $times[$i + 1] - $times[$i], range(0, count($times) - 2));
}

it('retransmits an INVITE with doubling intervals until a provisional arrives (Timer A)', function () {
    $times = [];
    $transaction = new InviteClientTransaction(outgoing('INVITE'), timedRecorder($times), new Timers(t1: 0.05));
    $transaction->start();

    settle(0.25);
    [$first, $second] = gapsBetween($times);

    expect($times)->toHaveCount(3)
        ->and($first)->toBeGreaterThanOrEqual(0.045)
        ->and($second)->toBeGreaterThan($first * 1.5);

    $transaction->receive(Response::for(outgoing('INVITE'), 100));
    settle(0.3);

    expect($times)->toHaveCount(3)->and($transaction->state())->toBe(TransactionState::Proceeding);
});

it('times out with a local 408 when nothing answers (Timer B)', function () {
    $sent = [];
    $transaction = new InviteClientTransaction(outgoing('INVITE'), recorder($sent), fastTimers());
    $transaction->start();

    $response = $transaction->awaitFinal();

    expect($response->status)->toBe(408)
        ->and($transaction->failedLocally())->toBeTrue()
        ->and($transaction->isTerminated())->toBeTrue();
});

it('keeps waiting while the call rings, past Timer B', function () {
    $sent = [];
    $transaction = new InviteClientTransaction(outgoing('INVITE'), recorder($sent), fastTimers());
    $transaction->start();
    $transaction->receive(Response::for(outgoing('INVITE'), 180, 'callee'));

    settle(0.8);

    expect($transaction->hasFinalResponse())->toBeFalse();
});

it('acknowledges a failure itself, with the INVITE Route and credentials (RFC 3261 17.1.1.3)', function () {
    $sent = [];
    $transaction = new InviteClientTransaction(outgoing('INVITE'), recorder($sent), fastTimers());
    $transaction->start();
    $busy = Response::for(outgoing('INVITE'), 486, 'callee');
    $transaction->receive($busy);

    $ack = end($sent);

    expect($transaction->awaitFinal()->status)->toBe(486)
        ->and($ack->method)->toBe('ACK')
        ->and((string) $ack->uri)->toBe('sip:1002@pbx')
        ->and($ack->branch())->toBe('z9hG4bKtest')
        ->and((string) $ack->cseq())->toBe('1 ACK')
        ->and($ack->to()->tag())->toBe('callee')
        ->and($ack->header('Route'))->toBe('<sip:edge;lr>')
        ->and($ack->header('Authorization'))->toBe('Digest username="1001"');
});

it('acknowledges every retransmission of the failure again', function () {
    $sent = [];
    $transaction = new InviteClientTransaction(outgoing('INVITE'), recorder($sent), fastTimers());
    $transaction->start();
    $busy = Response::for(outgoing('INVITE'), 486, 'callee');
    $transaction->receive($busy);
    $transaction->receive($busy);

    expect(array_map(fn ($m) => $m->method, $sent))->toBe(['INVITE', 'ACK', 'ACK']);
});

it('passes 2xx retransmissions up instead of acknowledging them (RFC 6026)', function () {
    $sent = [];
    $retransmissions = 0;
    $transaction = new InviteClientTransaction(outgoing('INVITE'), recorder($sent), fastTimers());
    $transaction->onSuccessRetransmission(function () use (&$retransmissions) {
        $retransmissions++;
    });
    $transaction->start();
    $ok = Response::for(outgoing('INVITE'), 200, 'callee');
    $transaction->receive($ok);
    $transaction->receive($ok);

    expect($transaction->state())->toBe(TransactionState::Accepted)
        ->and($retransmissions)->toBe(1)
        ->and(array_map(fn ($m) => $m->method, $sent))->toBe(['INVITE']);
});

it('tells listeners about provisional responses', function () {
    $sent = [];
    $seen = [];
    $transaction = new InviteClientTransaction(outgoing('INVITE'), recorder($sent), fastTimers());
    $transaction->onProvisional(function (Response $response) use (&$seen) {
        $seen[] = $response->status;
    });
    $transaction->start();
    $transaction->receive(Response::for(outgoing('INVITE'), 100));
    $transaction->receive(Response::for(outgoing('INVITE'), 180, 't'));

    expect($seen)->toBe([100, 180]);
});

it('retransmits a non-INVITE request with intervals capped at T2 (Timer E)', function () {
    $times = [];
    $transaction = new NonInviteClientTransaction(outgoing('OPTIONS'), timedRecorder($times), new Timers(t1: 0.05, t2: 0.2));
    $transaction->start();

    settle(0.8);
    $gaps = gapsBetween($times);

    expect($times)->toHaveCount(6)
        ->and($gaps[1])->toBeGreaterThan($gaps[0] * 1.5)
        ->and($gaps[3])->toBeLessThan(0.25)
        ->and($gaps[4])->toBeLessThan(0.25)
        ->and($gaps[4])->toBeGreaterThanOrEqual(0.18);
});

it('times out a non-INVITE request with a local 408 (Timer F)', function () {
    $sent = [];
    $transaction = new NonInviteClientTransaction(outgoing('OPTIONS'), recorder($sent), fastTimers());
    $transaction->start();

    expect($transaction->awaitFinal()->status)->toBe(408)->and($transaction->failedLocally())->toBeTrue();
});

it('completes a non-INVITE transaction and absorbs retransmitted responses (Timer K)', function () {
    $sent = [];
    $transaction = new NonInviteClientTransaction(outgoing('OPTIONS'), recorder($sent), fastTimers());
    $transaction->start();
    $transaction->receive(Response::for(outgoing('OPTIONS'), 200, 't'));
    $transaction->receive(Response::for(outgoing('OPTIONS'), 500, 't'));

    expect($transaction->awaitFinal()->status)->toBe(200)
        ->and($transaction->state())->toBe(TransactionState::Completed);

    settle(0.08);

    expect($transaction->isTerminated())->toBeTrue();
});

it('fails with a local 503 when the transport cannot send', function () {
    $transaction = new NonInviteClientTransaction(outgoing('OPTIONS'), fn () => null, fastTimers());
    $transaction->transportFailed();

    expect($transaction->awaitFinal()->status)->toBe(503)->and($transaction->failedLocally())->toBeTrue();
});

it('matches responses by branch and method, treating ACK as INVITE', function () {
    expect(InviteClientTransaction::keyFor('z9hG4bK1', 'ACK'))->toBe(InviteClientTransaction::keyFor('z9hG4bK1', 'INVITE'))
        ->and(InviteClientTransaction::keyFor('z9hG4bK1', 'CANCEL'))->not->toBe(InviteClientTransaction::keyFor('z9hG4bK1', 'INVITE'));
});
