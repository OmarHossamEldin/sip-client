<?php

use Reneknox\Sip\Message\Via;

it('creates a Via with rport and an RFC 3261 branch', function () {
    $via = Via::create('192.0.2.10', 5062, Via::newBranch());

    expect((string) $via)->toStartWith('SIP/2.0/UDP 192.0.2.10:5062;rport;branch=z9hG4bK')
        ->and($via->branch())->toStartWith(Via::MAGIC_COOKIE);
});

it('creates a different branch every time', function () {
    expect(Via::newBranch())->not->toBe(Via::newBranch());
});

it('parses transport, sent-by and parameters', function () {
    $via = Via::parse('SIP/2.0/udp pbx.example.com:5080 ;branch=z9hG4bK776;received=1.2.3.4');

    expect($via->transport)->toBe('UDP')
        ->and($via->sentBy())->toBe('pbx.example.com:5080')
        ->and($via->branch())->toBe('z9hG4bK776')
        ->and($via->parameters['received'])->toBe('1.2.3.4');
});

it('adds received when the source address differs (RFC 3261 18.2.1)', function () {
    $via = Via::parse('SIP/2.0/UDP pbx.example.com;branch=z9hG4bK1')->withReceivedFrom('10.0.0.1', 5060);

    expect($via->parameters['received'])->toBe('10.0.0.1')
        ->and($via->responseHost())->toBe('10.0.0.1')
        ->and($via->responsePort())->toBe(5060);
});

it('fills rport with the source port so the response goes back through the NAT (RFC 3581)', function () {
    $via = Via::parse('SIP/2.0/UDP 192.168.1.5:5060;rport;branch=z9hG4bK1')->withReceivedFrom('203.0.113.7', 40123);

    expect($via->parameters['received'])->toBe('203.0.113.7')
        ->and($via->parameters['rport'])->toBe('40123')
        ->and($via->responseHost())->toBe('203.0.113.7')
        ->and($via->responsePort())->toBe(40123);
});

it('answers to the sent-by port, or 5060 when there is none', function () {
    expect(Via::parse('SIP/2.0/UDP 10.0.0.1:5070;branch=z9hG4bK1')->responsePort())->toBe(5070)
        ->and(Via::parse('SIP/2.0/UDP 10.0.0.1;branch=z9hG4bK1')->responsePort())->toBe(5060);
});

it('rejects a malformed Via', function () {
    Via::parse('garbage');
})->throws(InvalidArgumentException::class);
