<?php

use Reneknox\Sip\Call\Call;
use Reneknox\Sip\Call\Enums\CallOutcome;
use Reneknox\Sip\Call\Enums\CallStatus;
use Tests\Support\ScriptedPbx;

it('places a call, acknowledges the answer and hangs up with BYE', function () {
    [$client, $pbx] = clientWithPbx();

    $call = $client->call('1002');

    expect($call->waitForAnswer())->toBeTrue()->and($call->status())->toBe(CallStatus::Answered);

    $call->hangUp();

    expect($call->waitUntilEnded())->toBe(CallOutcome::Completed)
        ->and($pbx->receivedMethods())->toBe(['INVITE', 'ACK', 'INVITE', 'ACK', 'BYE']);
});

it('sends the 2xx ACK and BYE along the dialog route to the callee contact (RFC 3261 12.2.1.1)', function () {
    [$client, $pbx] = clientWithPbx();
    $call = $client->call('1002');
    $call->waitForAnswer();
    $call->hangUp();
    $call->waitUntilEnded();

    [, , $invite, $ack, $bye] = $pbx->received;

    expect((string) $invite->uri)->toBe('sip:1002@10.0.0.1')
        ->and((string) $ack->uri)->toBe(ScriptedPbx::CALLEE_CONTACT)
        ->and($ack->header('Route'))->toBe(ScriptedPbx::RECORD_ROUTE)
        ->and((string) $ack->cseq())->toBe($invite->cseq()->number.' ACK')
        ->and($ack->header('Authorization'))->toBe($invite->header('Authorization'))
        ->and($ack->branch())->not->toBe($invite->branch())
        ->and((string) $bye->uri)->toBe(ScriptedPbx::CALLEE_CONTACT)
        ->and($bye->cseq()->number)->toBe($invite->cseq()->number + 1)
        ->and($bye->to()->tag())->toBe($pbx->toTagFor($invite));
});

it('tells listeners when the call rings, is answered and ends', function () {
    [$client] = clientWithPbx(fn (ScriptedPbx $pbx) => $pbx->provisionals = [100, 180, 180, 183]);
    $events = [];

    $call = $client->call(
        '1002',
        onRinging: function (Call $call) use (&$events) {
            $events[] = 'ringing';
        },
        onAnswered: function (Call $call) use (&$events) {
            $events[] = 'answered';
            $call->hangUp();
        },
        onEnded: function (Call $call, CallOutcome $outcome) use (&$events) {
            $events[] = 'ended:'.$outcome->value;
        },
    );
    $call->waitUntilEnded();
    settle();

    expect($events)->toBe(['ringing', 'answered', 'ended:completed']);
});

it('cancels when nobody answers within the ring time', function () {
    [$client, $pbx] = clientWithPbx(fn (ScriptedPbx $pbx) => $pbx->finalStatus = null);

    $outcome = $client->call('1002', ringFor: 0.05)->waitUntilEnded();
    $cancel = $pbx->receivedRequests('CANCEL')[0];
    $invite = $pbx->receivedRequests('INVITE')[1];

    expect($outcome)->toBe(CallOutcome::NoAnswer)
        ->and($pbx->receivedMethods())->toBe(['INVITE', 'ACK', 'INVITE', 'CANCEL', 'ACK'])
        ->and($cancel->branch())->toBe($invite->branch())
        ->and($cancel->cseq()->number)->toBe($invite->cseq()->number);
});

it('cancels when the caller hangs up while it rings', function () {
    [$client] = clientWithPbx(fn (ScriptedPbx $pbx) => $pbx->finalStatus = null);

    $call = $client->call('1002', onRinging: fn (Call $call) => $call->hangUp());

    expect($call->waitUntilEnded())->toBe(CallOutcome::Cancelled);
});

it('waits for a provisional response before it cancels (RFC 3261 9.1)', function () {
    [$client, $pbx] = clientWithPbx(function (ScriptedPbx $pbx) {
        $pbx->challenges = false;
        $pbx->provisionals = [];
        $pbx->finalStatus = null;
    });
    $pbx->on('INVITE', fn ($request, ScriptedPbx $pbx) => $pbx->respondLater(0.05, $request, 180));
    $pbx->on('CANCEL', function ($cancel, ScriptedPbx $pbx) {
        $pbx->respond($cancel, 200);
        $pbx->respond($pbx->receivedRequests('INVITE')[0], 487);
    });

    $call = $client->call('1002');
    $call->hangUp();
    settle(0.02);

    expect($pbx->receivedMethods())->not->toContain('CANCEL')
        ->and($call->status())->toBe(CallStatus::WaitingToCancel);

    expect($call->waitUntilEnded())->toBe(CallOutcome::Cancelled)
        ->and(array_values(array_unique($pbx->receivedMethods())))->toBe(['INVITE', 'CANCEL', 'ACK']);
});

it('counts 100 Trying as the provisional that allows a CANCEL', function () {
    [$client, $pbx] = clientWithPbx(function (ScriptedPbx $pbx) {
        $pbx->provisionals = [100];
        $pbx->finalStatus = null;
    });

    $outcome = $client->call('1002', ringFor: 0.03)->waitUntilEnded();

    expect($outcome)->toBe(CallOutcome::NoAnswer)->and($pbx->receivedMethods())->toContain('CANCEL');
});

it('gives up as cancelled when the hung-up INVITE never gets any response', function () {
    [$client, $pbx] = clientWithPbx();
    $pbx->on('INVITE', fn () => null);

    $call = $client->call('1002');
    $call->hangUp();

    expect($call->waitUntilEnded())->toBe(CallOutcome::Cancelled)
        ->and($pbx->receivedMethods())->not->toContain('CANCEL');
});

it('hangs up a call that is answered while the CANCEL is on its way', function () {
    [$client, $pbx] = clientWithPbx(fn (ScriptedPbx $pbx) => $pbx->finalStatus = null);
    $pbx->on('CANCEL', function ($cancel, ScriptedPbx $pbx) {
        $invite = $pbx->receivedRequests('INVITE')[1];
        $pbx->respond($invite, 200, ['Contact' => '<'.ScriptedPbx::CALLEE_CONTACT.'>']);
        $pbx->respond($cancel, 200);
    });

    $outcome = $client->call('1002', ringFor: 0.03)->waitUntilEnded();

    expect($outcome)->toBe(CallOutcome::NoAnswer)
        ->and(array_slice($pbx->receivedMethods(), -3))->toBe(['CANCEL', 'ACK', 'BYE']);
});

it('reports a busy callee', function () {
    [$client, $pbx] = clientWithPbx(fn (ScriptedPbx $pbx) => $pbx->finalStatus = 486);

    expect($client->call('1002')->waitUntilEnded())->toBe(CallOutcome::Busy)
        ->and($pbx->receivedMethods())->toBe(['INVITE', 'ACK', 'INVITE', 'ACK']);
});

it('reports an unreachable PBX at once when the network fails', function () {
    [$client, , $transport] = clientWithPbx();
    $transport->unreachable = true;

    $started = microtime(true);

    expect($client->call('1002')->waitUntilEnded())->toBe(CallOutcome::Unreachable)
        ->and(microtime(true) - $started)->toBeLessThan(0.3);
});

it('reports an unreachable PBX after Timer B when nothing answers', function () {
    [$client, $pbx] = clientWithPbx();
    $pbx->on('INVITE', fn () => null);

    expect($client->call('1002')->waitUntilEnded())->toBe(CallOutcome::Unreachable);
});

it('acknowledges a reliable 180 with PRACK (RFC 3262)', function () {
    [$client, $pbx] = clientWithPbx(function (ScriptedPbx $pbx) {
        $pbx->reliableRinging = true;
        $pbx->answerAfter = 0.03;
    });

    $call = $client->call('1002');
    $call->waitForAnswer();
    $prack = $pbx->receivedRequests('PRACK')[0];
    $invite = $pbx->receivedRequests('INVITE')[1];

    expect($prack->header('RAck'))->toBe('1 '.$invite->cseq()->number.' INVITE')
        ->and((string) $prack->uri)->toBe(ScriptedPbx::CALLEE_CONTACT)
        ->and($prack->cseq()->number)->toBe($invite->cseq()->number + 1);

    $call->hangUp();
    $call->waitUntilEnded();

    expect($pbx->receivedRequests('BYE')[0]->cseq()->number)->toBe($invite->cseq()->number + 2);
});

it('resends the ACK when the 2xx is retransmitted', function () {
    [$client, $pbx] = clientWithPbx(fn (ScriptedPbx $pbx) => $pbx->retransmitSuccess = true);

    $client->call('1002')->waitForAnswer();
    settle(0.05);

    $acks = array_slice($pbx->receivedRequests('ACK'), 1);

    expect($acks)->toHaveCount(2)->and((string) $acks[0])->toBe((string) $acks[1]);
});

it('offers SDP and keeps the answer', function () {
    [$client, $pbx] = clientWithPbx();

    $call = $client->call('1002');
    $call->waitForAnswer();
    $offer = $pbx->receivedRequests('INVITE')[1]->body;

    expect($offer)->toContain('m=audio '.$call->localDescription()->rtpPort.' RTP/AVP 0 8 101')
        ->and($call->remoteDescription())->toBe($offer)
        ->and((string) $call->remoteParty())->toBe('<sip:1002@10.0.0.1>')
        ->and($call->isIncoming)->toBeFalse()
        ->and($call->callId())->toBe($pbx->receivedRequests('INVITE')[1]->callId());
});

it('rings briefly and hangs up when answered, like the original library', function () {
    [$client, $pbx] = clientWithPbx();

    expect($client->ring('1002', for: 1))->toBe(CallOutcome::Completed)
        ->and($pbx->receivedMethods())->toBe(['INVITE', 'ACK', 'INVITE', 'ACK', 'BYE']);
});
