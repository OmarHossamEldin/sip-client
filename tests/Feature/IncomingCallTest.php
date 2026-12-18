<?php

use Reneknox\Sip\Call\Call;
use Reneknox\Sip\Call\Enums\CallOutcome;
use Reneknox\Sip\Call\Enums\CallStatus;
use Reneknox\Sip\Message\Response;
use Tests\Support\FakeTransport;
use Tests\Support\ScriptedPbx;

function incomingCall(Closure $handler, ?Closure $configure = null): array
{
    [$client, $pbx, $transport] = clientWithPbx($configure);
    $calls = [];
    $client->onIncomingCall(function (Call $call) use (&$calls, $handler) {
        $calls[] = $call;
        $handler($call);
    });

    $invite = $pbx->call();
    settle(0.005);

    return [$calls[0] ?? null, $invite, $pbx, $transport, $client];
}

function finalResponseTo(FakeTransport $transport, string $method): ?Response
{
    foreach ($transport->sentResponses() as $response) {
        if ($response->cseq()->method === $method && $response->isFinal()) {
            return $response;
        }
    }

    return null;
}

it('answers 480 when nobody listens for incoming calls', function () {
    [$client, $pbx, $transport] = clientWithPbx();

    $pbx->call();
    settle(0.005);

    expect($transport->sentStatuses())->toBe([100, 480]);
});

it('offers an incoming call with the caller and the SDP offer', function () {
    [$call] = incomingCall(fn () => null);

    expect($call)->toBeInstanceOf(Call::class)
        ->and($call->isIncoming)->toBeTrue()
        ->and($call->status())->toBe(CallStatus::Offered)
        ->and((string) $call->remoteParty())->toBe('"Caller" <sip:2000@10.0.0.1>')
        ->and($call->remoteDescription())->toContain('m=audio 4000');
});

it('answers with 200, SDP and Contact, and stops resending once the ACK arrives', function () {
    [$call, $invite, $pbx, $transport] = incomingCall(fn (Call $call) => $call->answer());

    $ok = finalResponseTo($transport, 'INVITE');
    settle(0.05);

    expect($ok->status)->toBe(200)
        ->and($ok->toTag())->toBe($call->localTag())
        ->and($ok->contentType())->toBe('application/sdp')
        ->and((string) $ok->contact())->toBe('<sip:1001@192.0.2.10:5062>')
        ->and($ok->headerValues('Allow'))->toContain('INVITE')
        ->and($transport->sentStatuses())->toBe([100, 200])
        ->and($call->status())->toBe(CallStatus::Answered)
        ->and($call->dialog()?->isConfirmed())->toBeTrue();
});

it('resends the 200 until the ACK comes, and hangs up when it never does (RFC 3261 13.3.1.4)', function () {
    [$call, , $pbx, $transport] = incomingCall(fn (Call $call) => $call->answer(), fn (ScriptedPbx $pbx) => $pbx->acknowledges = false);

    expect($call->waitUntilEnded())->toBe(CallOutcome::Completed)
        ->and(count($transport->sentResponses(200)))->toBeGreaterThan(3)
        ->and($pbx->receivedMethods())->toBe(['BYE']);
});

it('ends when the caller hangs up', function () {
    [$call, $invite, $pbx, $transport] = incomingCall(fn (Call $call) => $call->answer());

    $pbx->hangUp($invite, finalResponseTo($transport, 'INVITE'));

    expect($call->waitUntilEnded())->toBe(CallOutcome::Completed)
        ->and(finalResponseTo($transport, 'BYE')?->status)->toBe(200);
});

it('rings and then rejects', function () {
    [$call, , , $transport] = incomingCall(function (Call $call) {
        $call->ring();
        $call->reject(486);
    });

    expect($call->outcome())->toBe(CallOutcome::Rejected)
        ->and($transport->sentStatuses())->toBe([100, 180, 486])
        ->and($transport->sentResponses(180)[0]->toTag())->toBe($transport->sentResponses(486)[0]->toTag());
});

it('declines with 603 when hung up before answering', function () {
    [$call, , , $transport] = incomingCall(fn (Call $call) => $call->hangUp());

    expect($call->outcome())->toBe(CallOutcome::Declined)->and($transport->sentStatuses())->toBe([100, 603]);
});

it('stops ringing when the caller cancels: 200 for the CANCEL, 487 for the INVITE (RFC 3261 9.2)', function () {
    [$call, $invite, $pbx, $transport] = incomingCall(fn (Call $call) => $call->ring());

    $pbx->cancel($invite);
    settle(0.005);

    expect($call->outcome())->toBe(CallOutcome::Cancelled)
        ->and(finalResponseTo($transport, 'CANCEL')?->status)->toBe(200)
        ->and(finalResponseTo($transport, 'INVITE')?->status)->toBe(487);
});

it('answers a CANCEL that matches no call with 481', function () {
    [$client, $pbx, $transport] = clientWithPbx();
    $pbx->cancel($pbx->outOfDialog('OPTIONS'));
    settle(0.005);

    expect(finalResponseTo($transport, 'CANCEL')?->status)->toBe(481);
});

it('refuses to answer twice', function () {
    [$call] = incomingCall(fn (Call $call) => $call->answer());

    $call->answer();
})->throws(LogicException::class);

it('refuses to reject an answered call', function () {
    [$call] = incomingCall(fn (Call $call) => $call->answer());

    $call->reject();
})->throws(LogicException::class);
