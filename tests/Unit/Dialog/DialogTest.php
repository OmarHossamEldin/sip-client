<?php

use Reneknox\Sip\Dialog\Dialog;
use Reneknox\Sip\Message\Enums\Method;
use Reneknox\Sip\Message\Response;

function answered(array $recordRoutes = ['<sip:p1;lr>', '<sip:p2;lr>']): Response
{
    return Response::for(outgoing('INVITE'), 200, 'callee')
        ->withHeader('Contact', '<sip:1002@10.0.0.20:5060>')
        ->withHeaderValues('Record-Route', $recordRoutes);
}

it('builds the caller side from the INVITE and its answer (RFC 3261 12.1.2)', function () {
    $dialog = Dialog::asCaller(outgoing('INVITE'), answered());

    expect($dialog->callId)->toBe('c1')
        ->and($dialog->localTag)->toBe('me')
        ->and($dialog->remoteTag())->toBe('callee')
        ->and((string) $dialog->remoteTarget())->toBe('sip:1002@10.0.0.20:5060')
        ->and($dialog->routeSet())->toBe(['<sip:p2;lr>', '<sip:p1;lr>'])
        ->and($dialog->localSequence())->toBe(1)
        ->and($dialog->isConfirmed())->toBeTrue()
        ->and($dialog->id())->toBe(Dialog::idOfResponse(answered()));
});

it('builds the callee side from the incoming request (RFC 3261 12.1.1)', function () {
    $request = incoming('INVITE')->withHeader('Contact', '<sip:2000@10.0.0.1>')->withHeaderValues('Record-Route', ['<sip:p1;lr>', '<sip:p2;lr>']);
    $dialog = Dialog::asCallee($request, 'mine', 50);

    expect($dialog->localTag)->toBe('mine')
        ->and($dialog->remoteTag())->toBe('caller')
        ->and($dialog->routeSet())->toBe(['<sip:p1;lr>', '<sip:p2;lr>'])
        ->and((string) $dialog->remoteTarget())->toBe('sip:2000@10.0.0.1')
        ->and($dialog->localSequence())->toBe(50)
        ->and($dialog->isConfirmed())->toBeFalse();
});

it('sends in-dialog requests to the remote target with the route set (loose routing)', function () {
    $bye = Dialog::asCaller(outgoing('INVITE'), answered())->request(Method::BYE);

    expect((string) $bye->uri)->toBe('sip:1002@10.0.0.20:5060')
        ->and($bye->headerValues('Route'))->toBe(['<sip:p2;lr>', '<sip:p1;lr>'])
        ->and($bye->from()->tag())->toBe('me')
        ->and($bye->to()->tag())->toBe('callee')
        ->and($bye->callId())->toBe('c1')
        ->and((string) $bye->cseq())->toBe('2 BYE');
});

it('puts a strict router in the Request-URI and the target last in Route', function () {
    $bye = Dialog::asCaller(outgoing('INVITE'), answered(['<sip:loose;lr>', '<sip:strict>']))->request(Method::BYE);

    expect((string) $bye->uri)->toBe('sip:strict')
        ->and($bye->headerValues('Route'))->toBe(['<sip:loose;lr>', '<sip:1002@10.0.0.20:5060>']);
});

it('sends without Route when there is no route set', function () {
    expect(Dialog::asCaller(outgoing('INVITE'), answered([]))->request(Method::INFO)->hasHeader('Route'))->toBeFalse();
});

it('increments CSeq for new requests but not for ACK, which reuses the INVITE number', function () {
    $dialog = Dialog::asCaller(outgoing('INVITE'), answered());

    expect((string) $dialog->request(Method::ACK, 1)->cseq())->toBe('1 ACK')
        ->and((string) $dialog->request(Method::INFO)->cseq())->toBe('2 INFO')
        ->and((string) $dialog->request(Method::BYE)->cseq())->toBe('3 BYE');
});

it('rejects requests from the past and remembers the newest remote CSeq', function () {
    $dialog = Dialog::asCallee(incoming('INVITE')->withHeader('CSeq', '5 INVITE'), 'mine');

    expect($dialog->acceptsRemoteSequence(incoming('BYE')->withHeader('CSeq', '6 BYE')))->toBeTrue()
        ->and($dialog->acceptsRemoteSequence(incoming('INFO')->withHeader('CSeq', '4 INFO')))->toBeFalse();
});

it('takes the route set and target from the 2xx when an early dialog is confirmed', function () {
    $ringing = Response::for(outgoing('INVITE'), 180, 'callee')->withHeader('Contact', '<sip:early@10.0.0.30>');
    $dialog = Dialog::asCaller(outgoing('INVITE'), $ringing);

    expect($dialog->isConfirmed())->toBeFalse()->and($dialog->routeSet())->toBe([]);

    $dialog->confirm(answered());

    expect($dialog->isConfirmed())->toBeTrue()
        ->and($dialog->routeSet())->toBe(['<sip:p2;lr>', '<sip:p1;lr>'])
        ->and((string) $dialog->remoteTarget())->toBe('sip:1002@10.0.0.20:5060');
});

it('updates the remote target on a target refresh', function () {
    $dialog = Dialog::asCaller(outgoing('INVITE'), answered());
    $dialog->refreshTarget(incoming('INVITE')->withHeader('Contact', '<sip:moved@10.0.0.99>'));

    expect((string) $dialog->remoteTarget())->toBe('sip:moved@10.0.0.99');
});

it('matches an incoming request to the dialog it belongs to', function () {
    $request = incoming('BYE')->withHeader('To', '<sip:1001@pbx>;tag=mine');

    expect(Dialog::idOfIncomingRequest($request))->toBe(Dialog::idFor('in-1', 'mine', 'caller'));
});
