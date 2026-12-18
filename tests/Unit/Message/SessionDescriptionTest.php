<?php

use Reneknox\Sip\Message\SessionDescription;

it('offers PCMU, PCMA and telephone-event on the given address', function () {
    $sdp = (string) new SessionDescription('192.0.2.10', 10000, '-', 42);

    expect($sdp)->toContain("o=- 42 1 IN IP4 192.0.2.10\r\n")
        ->toContain("c=IN IP4 192.0.2.10\r\n")
        ->toContain("m=audio 10000 RTP/AVP 0 8 101\r\n")
        ->toContain("a=rtpmap:101 telephone-event/8000\r\n")
        ->toContain("a=sendrecv\r\n")
        ->toEndWith("\r\n");
});

it('bumps the version when the session changes (RFC 4566)', function () {
    $held = (new SessionDescription('192.0.2.10', 10000, '-', 42))->nextVersion(SessionDescription::SEND_ONLY);

    expect($held->version)->toBe(2)
        ->and((string) $held)->toContain('o=- 42 2 IN IP4')->toContain("a=sendonly\r\n");
});

it('reads the media direction of an SDP body', function () {
    expect(SessionDescription::directionOf("v=0\r\na=inactive\r\n"))->toBe('inactive')
        ->and(SessionDescription::directionOf("v=0\r\n"))->toBe('sendrecv');
});
