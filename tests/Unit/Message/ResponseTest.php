<?php

use Reneknox\Sip\Message\Headers;
use Reneknox\Sip\Message\Request;
use Reneknox\Sip\Message\Response;
use Reneknox\Sip\Message\Uri;

function sampleInvite(): Request
{
    return new Request('INVITE', new Uri('1001', '192.0.2.10'), Headers::from([
        'Via' => ['SIP/2.0/UDP 10.0.0.1:5060;branch=z9hG4bK1;received=10.0.0.1', 'SIP/2.0/UDP 10.0.0.2;branch=z9hG4bK2'],
        'Max-Forwards' => '70',
        'From' => '<sip:2000@10.0.0.1>;tag=caller',
        'To' => '<sip:1001@10.0.0.1>',
        'Call-ID' => 'call-1',
        'CSeq' => '7 INVITE',
        'Timestamp' => '54',
    ]));
}

it('copies Via, From, To, Call-ID and CSeq from the request (RFC 3261 8.2.6)', function () {
    $response = Response::for(sampleInvite(), 180, 'callee');

    expect($response->headerValues('Via'))->toBe(sampleInvite()->headerValues('Via'))
        ->and($response->header('From'))->toBe('<sip:2000@10.0.0.1>;tag=caller')
        ->and($response->toTag())->toBe('callee')
        ->and($response->callId())->toBe('call-1')
        ->and((string) $response->cseq())->toBe('7 INVITE')
        ->and($response->startLine())->toBe('SIP/2.0 180 Ringing')
        ->and($response->hasHeader('Max-Forwards'))->toBeFalse();
});

it('adds no To tag to 100 Trying but echoes the Timestamp', function () {
    $trying = Response::for(sampleInvite(), 100, 'callee');

    expect($trying->toTag())->toBeNull()->and($trying->header('Timestamp'))->toBe('54');
});

it('keeps an existing To tag', function () {
    $request = sampleInvite()->withHeader('To', '<sip:1001@10.0.0.1>;tag=existing');

    expect(Response::for($request, 200, 'other')->toTag())->toBe('existing');
});

it('uses a custom reason phrase', function () {
    expect(Response::for(sampleInvite(), 503, reason: 'Transport Error')->reason)->toBe('Transport Error')
        ->and(Response::reasonFor(299))->toBe('Unknown');
});

it('classifies status codes', function (int $status, bool $provisional, bool $success, bool $challenge) {
    $response = Response::for(sampleInvite(), $status);

    expect($response->isProvisional())->toBe($provisional)
        ->and($response->isFinal())->toBe(! $provisional)
        ->and($response->isSuccess())->toBe($success)
        ->and($response->isChallenge())->toBe($challenge);
})->with([
    [100, true, false, false], [183, true, false, false], [200, false, true, false],
    [401, false, false, true], [407, false, false, true], [486, false, false, false],
]);

it('says which responses create a dialog', function () {
    expect(Response::for(sampleInvite(), 180, 't')->createsDialog())->toBeTrue()
        ->and(Response::for(sampleInvite(), 200, 't')->createsDialog())->toBeTrue()
        ->and(Response::for(sampleInvite(), 180)->createsDialog())->toBeFalse()
        ->and(Response::for(sampleInvite(), 486, 't')->createsDialog())->toBeFalse();
});

it('recognises reliable provisional responses (RFC 3262)', function () {
    $ringing = Response::for(sampleInvite(), 180, 't');

    expect($ringing->withHeader('Require', '100rel')->withHeader('RSeq', '1')->isReliableProvisional())->toBeTrue()
        ->and($ringing->withHeader('RSeq', '1')->isReliableProvisional())->toBeFalse()
        ->and($ringing->withHeader('Require', '100rel')->isReliableProvisional())->toBeFalse();
});

it('lists Record-Route entries in order', function () {
    $response = Response::for(sampleInvite(), 200, 't')->withHeaderValues('Record-Route', ['<sip:p1;lr>', '<sip:p2;lr>']);

    expect($response->recordRoutes())->toBe(['<sip:p1;lr>', '<sip:p2;lr>']);
});
