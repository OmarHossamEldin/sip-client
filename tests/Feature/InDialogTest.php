<?php

use Reneknox\Sip\Call\Call;
use Reneknox\Sip\Call\Enums\CallOutcome;
use Reneknox\Sip\Message\Request;
use Reneknox\Sip\Message\Via;

function answeredCall(): array
{
    [$client, $pbx, $transport] = clientWithPbx();
    $call = $client->call('1002');
    $call->waitForAnswer();

    return [$call, $pbx, $transport, $pbx->receivedRequests('INVITE')[1]];
}

it('sends DTMF digits as INFO requests', function () {
    [$call, $pbx] = answeredCall();

    expect($call->sendDtmf('1#'))->toBeTrue()
        ->and(array_map(fn (Request $info) => $info->body, $pbx->receivedRequests('INFO')))
        ->toBe(["Signal=1\r\nDuration=160\r\n", "Signal=#\r\nDuration=160\r\n"]);
});

it('puts the call on hold and resumes it with re-INVITEs', function () {
    [$call, $pbx] = answeredCall();

    expect($call->hold())->toBeTrue()->and($call->resume())->toBeTrue();
    settle();

    [, , $hold, $resume] = $pbx->receivedRequests('INVITE');
    $acks = $pbx->receivedRequests('ACK');

    expect($hold->body)->toContain('a=sendonly')->toContain(' 2 IN IP4')
        ->and($resume->body)->toContain('a=sendrecv')->toContain(' 3 IN IP4')
        ->and($hold->to()->tag())->not->toBeNull()
        ->and(array_slice(array_map(fn (Request $ack) => $ack->cseq()->number, $acks), -2))
        ->toBe([$hold->cseq()->number, $resume->cseq()->number]);
});

it('transfers the call with REFER and reports the NOTIFY progress (RFC 3515)', function () {
    [$call, $pbx, $transport, $invite] = answeredCall();
    $progress = [];
    $call->onTransferProgress(function (Call $call, int $status) use (&$progress) {
        $progress[] = $status;
    });

    expect($call->transferTo('1003'))->toBeTrue();

    $pbx->sendInDialog($invite, 'NOTIFY', ['Event' => 'refer', 'Subscription-State' => 'terminated;reason=noresource'], "SIP/2.0 200 OK\r\n", 'message/sipfrag');
    settle(0.005);

    expect($pbx->receivedRequests('REFER')[0]->header('Refer-To'))->toBe('<sip:1003@10.0.0.1>')
        ->and($progress)->toBe([200])
        ->and(array_slice($transport->sentStatuses(), -1))->toBe([200]);
});

it('ends when the other side hangs up', function () {
    [$call, $pbx, $transport, $invite] = answeredCall();

    $pbx->sendInDialog($invite, 'BYE');

    expect($call->waitUntilEnded())->toBe(CallOutcome::Completed)
        ->and($transport->sentStatuses())->toBe([200]);
});

it('hears DTMF sent by the other side', function () {
    [$call, $pbx, , $invite] = answeredCall();
    $digits = [];
    $call->onDtmf(function (Call $call, string $digit) use (&$digits) {
        $digits[] = $digit;
    });

    $pbx->sendInDialog($invite, 'INFO', [], "Signal=5\r\nDuration=100\r\n", 'application/dtmf-relay');
    settle(0.005);

    expect($digits)->toBe(['5']);
});

it('answers a re-INVITE and an UPDATE from the other side', function () {
    [$call, $pbx, $transport, $invite] = answeredCall();

    $pbx->sendInDialog($invite, 'INVITE', [], "v=0\r\na=sendonly\r\n", 'application/sdp');
    $pbx->sendInDialog($invite, 'UPDATE');
    settle(0.005);

    $responses = array_values(array_filter($transport->sentResponses(), fn ($r) => $r->isFinal()));

    expect(array_map(fn ($r) => $r->cseq()->method.' '.$r->status, $responses))->toBe(['INVITE 200', 'UPDATE 200'])
        ->and($responses[0]->contentType())->toBe('application/sdp')
        ->and($call->remoteDescription())->toContain('a=sendonly')
        ->and((string) $call->dialog()?->remoteTarget())->toBe('sip:1002@10.0.0.20:5060');
});

it('rejects an in-dialog request that comes out of order with 500 (RFC 3261 12.2.2)', function () {
    [, $pbx, $transport, $invite] = answeredCall();

    $info = $pbx->sendInDialog($invite, 'INFO');
    $pbx->sendRequest($info->withHeader('CSeq', '1 INFO')->withTopVia(Via::create('10.0.0.1', 5060, Via::newBranch())));
    settle(0.005);

    expect($transport->sentStatuses())->toBe([200, 500]);
});

it('only allows in-dialog actions on an answered call', function () {
    [$client] = clientWithPbx(fn ($pbx) => $pbx->finalStatus = null);

    $client->call('1002')->sendDtmf('1');
})->throws(LogicException::class);

it('does not hold a call that is not answered', function () {
    [$client] = clientWithPbx(fn ($pbx) => $pbx->finalStatus = null);

    expect($client->call('1002')->hold())->toBeFalse();
});
