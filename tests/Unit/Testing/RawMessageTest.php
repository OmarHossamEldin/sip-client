<?php

use Reneknox\Sip\Testing\RawMessage;

it('fills placeholders and works out the body length', function () {
    $message = RawMessage::fill("MESSAGE sip:[username]@[remote_ip] SIP/2.0\nVia: SIP/2.0/[transport] [local_ip]:[local_port];branch=[branch]\nCall-ID: [call_id]\nContent-Length: [len]\n\nhello", [
        'username' => '1002',
        'remote_ip' => 'pbx',
        'transport' => 'UDP',
        'local_ip' => '192.0.2.10',
        'local_port' => '5062',
        'branch' => 'z9hG4bKraw',
        'call_id' => 'abc',
    ]);

    expect($message)->toBe("MESSAGE sip:1002@pbx SIP/2.0\r\nVia: SIP/2.0/UDP 192.0.2.10:5062;branch=z9hG4bKraw\r\nCall-ID: abc\r\nContent-Length: 5\r\n\r\nhello");
});

it('ends a message without a body with an empty line', function () {
    expect(RawMessage::fill("\n  OPTIONS sip:pbx SIP/2.0\nContent-Length: [len]\n", []))->toBe("OPTIONS sip:pbx SIP/2.0\r\nContent-Length: 0\r\n\r\n");
});

it('leaves the bytes alone when tidying is off', function () {
    expect(RawMessage::fill("BROKEN\n[call_id]\x00", ['call_id' => 'x'], tidy: false))->toBe("BROKEN\nx\x00");
});

it('reads the Call-ID, also in compact form', function () {
    expect(RawMessage::callId("OPTIONS sip:pbx SIP/2.0\r\nCall-ID: abc@host\r\n\r\n"))->toBe('abc@host')
        ->and(RawMessage::callId("OPTIONS sip:pbx SIP/2.0\r\ni: short\r\n\r\n"))->toBe('short')
        ->and(RawMessage::callId('garbage'))->toBeNull();
});
