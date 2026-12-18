<?php

use Reneknox\Sip\Message\Via;
use Reneknox\Sip\Transport\Enums\Protocol;

it('knows which transports are reliable and their default ports', function () {
    expect(Protocol::Udp->isReliable())->toBeFalse()
        ->and(Protocol::Tcp->isReliable())->toBeTrue()
        ->and(Protocol::Tls->isReliable())->toBeTrue()
        ->and(Protocol::Udp->defaultPort())->toBe(5060)
        ->and(Protocol::Tcp->defaultPort())->toBe(5060)
        ->and(Protocol::Tls->defaultPort())->toBe(5061);
});

it('names the transport for Contact URIs, except UDP which is the default', function () {
    expect(Protocol::Udp->uriParameter())->toBeNull()
        ->and(Protocol::Tcp->uriParameter())->toBe('tcp')
        ->and(Protocol::Tls->uriParameter())->toBe('tls');
});

it('writes the transport into the Via', function () {
    expect((string) Via::create('192.0.2.10', 5062, 'z9hG4bK1', 'tls'))->toBe('SIP/2.0/TLS 192.0.2.10:5062;rport;branch=z9hG4bK1');
});

it('answers TLS requests without a port on 5061', function () {
    expect(Via::parse('SIP/2.0/TLS pbx;branch=z9hG4bK1')->responsePort())->toBe(5061)
        ->and(Via::parse('SIP/2.0/TCP pbx;branch=z9hG4bK1')->responsePort())->toBe(5060);
});
