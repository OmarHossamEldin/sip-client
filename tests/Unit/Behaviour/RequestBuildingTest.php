<?php

use Reneknox\Sip\Behaviour\CancelBehaviour;
use Reneknox\Sip\Behaviour\InfoBehaviour;
use Reneknox\Sip\Behaviour\InviteBehaviour;
use Reneknox\Sip\Behaviour\MessageBehaviour;
use Reneknox\Sip\Behaviour\NotifyBehaviour;
use Reneknox\Sip\Behaviour\OptionsBehaviour;
use Reneknox\Sip\Behaviour\PrackBehaviour;
use Reneknox\Sip\Behaviour\PublishBehaviour;
use Reneknox\Sip\Behaviour\ReferBehaviour;
use Reneknox\Sip\Behaviour\RegisterBehaviour;
use Reneknox\Sip\Behaviour\SubscribeBehaviour;
use Reneknox\Sip\Behaviour\UpdateBehaviour;
use Reneknox\Sip\Dialog\Dialog;
use Reneknox\Sip\Message\Response;
use Reneknox\Sip\Message\SessionDescription;
use Reneknox\Sip\Message\Uri;

function establishedDialog(): Dialog
{
    return Dialog::asCaller(outgoing('INVITE'), answered());
}

it('builds an INVITE offer with SDP, Contact and 100rel support', function () {
    $invite = testAgent()->behaviour(InviteBehaviour::class)->offer(Uri::parse('sip:1002@10.0.0.1'), new SessionDescription('192.0.2.10', 10000, '-', 1));

    expect($invite->method)->toBe('INVITE')
        ->and($invite->contentType())->toBe('application/sdp')
        ->and($invite->header('Supported'))->toBe('100rel')
        ->and((string) $invite->contact())->toBe('<sip:1001@192.0.2.10:5062>')
        ->and($invite->from()->tag())->not->toBeNull()
        ->and($invite->to()->tag())->toBeNull()
        ->and((string) $invite->cseq())->toBe('1 INVITE');
});

it('builds a CANCEL that matches the INVITE (RFC 3261 9.1)', function () {
    $cancel = testAgent()->behaviour(CancelBehaviour::class)->for(outgoing('INVITE')->withHeader('Require', 'timer'));

    expect($cancel->method)->toBe('CANCEL')
        ->and((string) $cancel->uri)->toBe('sip:1002@pbx')
        ->and($cancel->branch())->toBe('z9hG4bKtest')
        ->and($cancel->header('To'))->toBe('<sip:1002@pbx>')
        ->and((string) $cancel->cseq())->toBe('1 CANCEL')
        ->and($cancel->header('Route'))->toBe('<sip:edge;lr>')
        ->and($cancel->hasHeader('Require'))->toBeFalse()
        ->and($cancel->hasHeader('Authorization'))->toBeFalse();
});

it('builds an ACK for a 2xx with the INVITE CSeq number and credentials (RFC 3261 13.2.2.4)', function () {
    $ack = testAgent()->ack()->forSuccess(establishedDialog(), outgoing('INVITE'));

    expect((string) $ack->cseq())->toBe('1 ACK')
        ->and((string) $ack->uri)->toBe('sip:1002@10.0.0.20:5060')
        ->and($ack->header('Authorization'))->toBe('Digest username="1001"');
});

it('builds a PRACK with RAck for a reliable provisional (RFC 3262)', function () {
    $ringing = Response::for(outgoing('INVITE'), 180, 'callee')->withHeader('Require', '100rel')->withHeader('RSeq', '7');
    $prack = testAgent()->behaviour(PrackBehaviour::class)->for(establishedDialog(), $ringing);

    expect($prack->method)->toBe('PRACK')->and($prack->header('RAck'))->toBe('7 1 INVITE');
});

it('builds DTMF INFO bodies and reads them back (application/dtmf-relay)', function () {
    $info = testAgent()->behaviour(InfoBehaviour::class)->dtmf(establishedDialog(), '#', 250);

    expect($info->contentType())->toBe(InfoBehaviour::DTMF_CONTENT_TYPE)
        ->and($info->body)->toBe("Signal=#\r\nDuration=250\r\n")
        ->and(InfoBehaviour::digitIn($info))->toBe('#')
        ->and(InfoBehaviour::digitIn($info->withBody('Signal=5', 'text/plain')))->toBeNull();
});

it('refuses digits DTMF cannot carry', function () {
    testAgent()->behaviour(InfoBehaviour::class)->dtmf(establishedDialog(), 'x');
})->throws(InvalidArgumentException::class);

it('builds a REFER with Refer-To and Referred-By (RFC 3515)', function () {
    $refer = testAgent()->behaviour(ReferBehaviour::class)->in(establishedDialog(), Uri::parse('sip:1003@pbx'));

    expect($refer->header('Refer-To'))->toBe('<sip:1003@pbx>')
        ->and($refer->header('Referred-By'))->toBe('<sip:1001@10.0.0.1>')
        ->and($refer->hasHeader('Contact'))->toBeTrue()
        ->and(ReferBehaviour::transferStatus("SIP/2.0 180 Ringing\r\n"))->toBe(180)
        ->and(ReferBehaviour::transferStatus('nonsense'))->toBeNull();
});

it('builds REGISTER requests for registering, unregistering all and querying', function () {
    $register = testAgent()->behaviour(RegisterBehaviour::class);

    $add = $register->request('reg-1', 3, '<sip:1001@192.0.2.10:5062>', 600);
    $all = $register->request('reg-1', 4, RegisterBehaviour::ALL_BINDINGS, 0);
    $query = $register->request('reg-1', 5, null, null);

    expect((string) $add->uri)->toBe('sip:10.0.0.1')
        ->and($add->header('To'))->toBe('<sip:1001@10.0.0.1>')
        ->and($add->callId())->toBe('reg-1')
        ->and((string) $add->cseq())->toBe('3 REGISTER')
        ->and($add->header('Expires'))->toBe('600')
        ->and($all->header('Contact'))->toBe('*')
        ->and($all->header('Expires'))->toBe('0')
        ->and($query->hasHeader('Contact'))->toBeFalse()
        ->and($query->hasHeader('Expires'))->toBeFalse();
});

it('builds OPTIONS, MESSAGE, SUBSCRIBE, PUBLISH and UPDATE requests', function () {
    $agent = testAgent();
    $target = Uri::parse('sip:1002@10.0.0.1');

    $options = $agent->behaviour(OptionsBehaviour::class)->request($target);
    $message = $agent->behaviour(MessageBehaviour::class)->request($target, 'hello');
    $subscribe = $agent->behaviour(SubscribeBehaviour::class)->initial($target, 'presence', 600, 'application/pidf+xml');
    $publish = $agent->behaviour(PublishBehaviour::class)->request('presence', 3600, 'etag1', '<p/>', 'application/pidf+xml');
    $update = $agent->behaviour(UpdateBehaviour::class)->in(establishedDialog(), new SessionDescription('192.0.2.10', 10000, '-', 1));

    expect($options->header('Accept'))->toBe('application/sdp')
        ->and($options->hasHeader('Contact'))->toBeFalse()
        ->and($message->body)->toBe('hello')
        ->and($message->contentType())->toBe('text/plain')
        ->and($subscribe->header('Event'))->toBe('presence')
        ->and($subscribe->header('Expires'))->toBe('600')
        ->and($subscribe->header('Accept'))->toBe('application/pidf+xml')
        ->and($publish->header('SIP-If-Match'))->toBe('etag1')
        ->and((string) $publish->uri)->toBe('sip:1001@10.0.0.1')
        ->and($update->contentType())->toBe('application/sdp')
        ->and($update->hasHeader('Contact'))->toBeTrue();
});

it('reads the event package without its parameters', function () {
    expect(NotifyBehaviour::eventPackage('Refer;id=7'))->toBe('refer');
});
