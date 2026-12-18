<?php

use Reneknox\Sip\Message\Uri;

it('parses a full SIP URI', function () {
    $uri = Uri::parse('sip:1001@pbx.example.com:5080;transport=udp;lr?subject=x');

    expect($uri->scheme)->toBe('sip')
        ->and($uri->user)->toBe('1001')
        ->and($uri->host)->toBe('pbx.example.com')
        ->and($uri->port)->toBe(5080)
        ->and($uri->parameter('transport'))->toBe('udp')
        ->and($uri->hasParameter('lr'))->toBeTrue()
        ->and((string) $uri)->toBe('sip:1001@pbx.example.com:5080;transport=udp;lr');
});

it('parses a URI without user or port', function () {
    $uri = Uri::parse('SIPS:pbx.example.com');

    expect($uri->scheme)->toBe('sips')
        ->and($uri->user)->toBeNull()
        ->and($uri->port)->toBeNull()
        ->and($uri->hostPort())->toBe('pbx.example.com');
});

it('parses an IPv6 host', function () {
    $uri = Uri::parse('sip:alice@[2001:db8::1]:5060');

    expect($uri->host)->toBe('[2001:db8::1]')->and($uri->port)->toBe(5060);
});

it('rejects text that is not a SIP URI', function () {
    Uri::parse('http://example.com');
})->throws(InvalidArgumentException::class);

it('turns a bare extension, a user@host and a full URI into targets', function (string $target, string $expected) {
    expect((string) Uri::forTarget($target, 'pbx.local'))->toBe($expected);
})->with([
    'extension' => ['1002', 'sip:1002@pbx.local'],
    'feature code' => ['*43', 'sip:*43@pbx.local'],
    'user at host' => ['1002@other.host', 'sip:1002@other.host'],
    'full uri' => ['sip:1002@other.host:5070', 'sip:1002@other.host:5070'],
]);

it('adds parameters and drops the user without changing the original', function () {
    $uri = Uri::parse('sip:1001@pbx');

    expect((string) $uri->withParameter('lr', null))->toBe('sip:1001@pbx;lr')
        ->and((string) $uri->withoutUser())->toBe('sip:pbx')
        ->and((string) $uri)->toBe('sip:1001@pbx');
});
