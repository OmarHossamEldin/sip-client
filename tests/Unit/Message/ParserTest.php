<?php

use Reneknox\Sip\Message\Parser;
use Reneknox\Sip\Message\Request;
use Reneknox\Sip\Message\Response;

it('parses a response with compact headers, folded lines and a body', function () {
    $raw = "SIP/2.0 200 OK\r\n"
        ."v: SIP/2.0/UDP 192.0.2.10:5062;branch=z9hG4bK1\r\n"
        ."f: <sip:1001@pbx>;tag=a\r\n"
        ."t: <sip:1002@pbx>;tag=b\r\n"
        ."i: call-1\r\n"
        ."CSeq: 1 INVITE\r\n"
        ."Subject: a long\r\n"
        ."  subject\r\n"
        ."c: application/sdp\r\n"
        ."l: 3\r\n"
        ."\r\n"
        .'v=0trailing';

    $response = Parser::parse($raw);

    expect($response)->toBeInstanceOf(Response::class)
        ->and($response->status)->toBe(200)
        ->and($response->reason)->toBe('OK')
        ->and($response->callId())->toBe('call-1')
        ->and($response->toTag())->toBe('b')
        ->and($response->header('Subject'))->toBe('a long subject')
        ->and($response->contentType())->toBe('application/sdp')
        ->and($response->body)->toBe('v=0');
});

it('parses a request and uppercases the method', function () {
    $request = Parser::parse("bye sip:1001@192.0.2.10:5062 SIP/2.0\nCall-ID: x\n\n");

    expect($request)->toBeInstanceOf(Request::class)
        ->and($request->method)->toBe('BYE')
        ->and((string) $request->uri)->toBe('sip:1001@192.0.2.10:5062');
});

it('reads a message it rendered itself', function () {
    $raw = "OPTIONS sip:pbx SIP/2.0\r\nCall-ID: x\r\nContent-Length: 0\r\n\r\n";

    expect((string) Parser::parse($raw))->toBe($raw);
});

it('ignores keep-alive line breaks and returns null for garbage', function (string $raw) {
    expect(Parser::parse($raw))->toBeNull();
})->with([
    'empty' => [''],
    'keep-alive' => ["\r\n\r\n"],
    'http' => ["HTTP/1.1 200 OK\r\n\r\n"],
    'bad uri' => ["INVITE nonsense SIP/2.0\r\n\r\n"],
]);
