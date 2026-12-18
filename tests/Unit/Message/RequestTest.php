<?php

use Reneknox\Sip\Message\Enums\Method;
use Reneknox\Sip\Message\Request;
use Reneknox\Sip\Message\Uri;
use Reneknox\Sip\Message\Via;

it('renders the request line, headers, an automatic Content-Length and the body', function () {
    $request = Request::create(Method::MESSAGE, new Uri('1002', 'pbx'))
        ->withHeader('Call-ID', 'c1')
        ->withBody('hi', 'text/plain');

    expect((string) $request)->toBe("MESSAGE sip:1002@pbx SIP/2.0\r\nCall-ID: c1\r\nContent-Type: text/plain\r\nContent-Length: 2\r\n\r\nhi");
});

it('ends a message without a body with an empty line', function () {
    expect((string) Request::create('OPTIONS', new Uri(null, 'pbx')))->toEndWith("Content-Length: 0\r\n\r\n");
});

it('knows its method and branch', function () {
    $request = Request::create(Method::INVITE, new Uri('1', 'h'))->withHeader('Via', (string) Via::create('h', 5060, 'z9hG4bKabc'));

    expect($request->is(Method::INVITE))->toBeTrue()
        ->and($request->knownMethod())->toBe(Method::INVITE)
        ->and($request->branch())->toBe('z9hG4bKabc')
        ->and(Request::create('FOO', new Uri('1', 'h'))->knownMethod())->toBeNull();
});

it('replaces only the top Via', function () {
    $request = Request::create(Method::INVITE, new Uri('1', 'h'))
        ->withHeaderValues('Via', ['SIP/2.0/UDP a;branch=z9hG4bK1', 'SIP/2.0/UDP b;branch=z9hG4bK2'])
        ->withTopVia(Via::parse('SIP/2.0/UDP c;branch=z9hG4bK3'));

    expect(array_map(fn (Via $via) => $via->host, $request->vias()))->toBe(['c', 'b']);
});

it('removes the body and its content type together', function () {
    $request = Request::create(Method::INFO, new Uri('1', 'h'))->withBody('x', 'text/plain')->withBody('');

    expect($request->hasHeader('Content-Type'))->toBeFalse()->and($request->body)->toBe('');
});

it('reads the content type without parameters', function () {
    expect(Request::create(Method::INFO, new Uri('1', 'h'))->withBody('x', 'Text/Plain; charset=utf-8')->contentType())->toBe('text/plain');
});

it('says when the identity headers are missing or broken', function () {
    $request = Request::create(Method::OPTIONS, new Uri(null, 'h'));

    expect($request->hasValidIdentity())->toBeFalse()
        ->and($request->withHeader('Via', 'SIP/2.0/UDP h;branch=z9hG4bK1')->withHeader('From', '<sip:a@h>')->withHeader('To', '<sip:b@h>')->withHeader('Call-ID', 'c')->withHeader('CSeq', '1 OPTIONS')->hasValidIdentity())->toBeTrue()
        ->and($request->withHeader('Via', 'nonsense')->withHeader('From', '<sip:a@h>')->withHeader('To', '<sip:b@h>')->withHeader('Call-ID', 'c')->withHeader('CSeq', '1 OPTIONS')->hasValidIdentity())->toBeFalse();
});

it('throws when a required header is read but missing', function () {
    Request::create(Method::OPTIONS, new Uri(null, 'h'))->callId();
})->throws(InvalidArgumentException::class, 'Missing Call-ID header');
