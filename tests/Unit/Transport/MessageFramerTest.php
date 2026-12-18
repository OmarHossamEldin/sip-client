<?php

use Reneknox\Sip\Transport\MessageFramer;

$options = "OPTIONS sip:pbx SIP/2.0\r\nCall-ID: a\r\nContent-Length: 0\r\n\r\n";
$message = "MESSAGE sip:pbx SIP/2.0\r\nCall-ID: b\r\nContent-Length: 5\r\n\r\nhello";

it('returns a complete message', function () use ($options) {
    expect((new MessageFramer)->push($options))->toBe([$options]);
});

it('waits for the rest of a message that arrives in pieces', function () use ($message) {
    $framer = new MessageFramer;

    expect($framer->push(substr($message, 0, 20)))->toBe([])
        ->and($framer->push(substr($message, 20, 20)))->toBe([])
        ->and($framer->push(substr($message, 40)))->toBe([$message])
        ->and($framer->pendingBytes())->toBe(0);
});

it('splits several messages that arrive together, using Content-Length', function () use ($options, $message) {
    expect((new MessageFramer)->push($message.$options.$message))->toBe([$message, $options, $message]);
});

it('skips CRLF keep-alives between messages', function () use ($options) {
    expect((new MessageFramer)->push("\r\n\r\n".$options."\r\n".$options))->toBe([$options, $options]);
});

it('reads the compact Content-Length header', function () {
    $compact = "MESSAGE sip:pbx SIP/2.0\r\nl: 2\r\n\r\nhi";

    expect((new MessageFramer)->push($compact.'tail'))->toBe([$compact]);
});

it('treats a message without Content-Length as having no body', function () {
    expect((new MessageFramer)->push("OPTIONS sip:pbx SIP/2.0\r\n\r\nNEXT"))->toBe(["OPTIONS sip:pbx SIP/2.0\r\n\r\n"]);
});

it('refuses a header block that never ends', function () {
    (new MessageFramer)->push(str_repeat('x', MessageFramer::MAX_HEADER_BYTES + 1));
})->throws(RuntimeException::class);

it('refuses an oversized body', function () {
    (new MessageFramer)->push("MESSAGE sip:pbx SIP/2.0\r\nContent-Length: 99999999\r\n\r\n");
})->throws(RuntimeException::class);
