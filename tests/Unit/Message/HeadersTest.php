<?php

use Reneknox\Sip\Message\Headers;

it('finds headers by full name, compact name and any case', function () {
    $headers = Headers::fromLines([['i', 'abc@host'], ['f', '<sip:a@b>;tag=1'], ['k', '100rel']]);

    expect($headers->get('Call-ID'))->toBe('abc@host')
        ->and($headers->get('FROM'))->toBe('<sip:a@b>;tag=1')
        ->and($headers->get('supported'))->toBe('100rel')
        ->and($headers->has('Contact'))->toBeFalse();
});

it('splits comma-separated headers but keeps commas inside quotes and angle brackets', function () {
    $headers = Headers::fromLines([
        ['Contact', '"Doe, John" <sip:j@h;a=1,2>, <sip:k@h>'],
        ['Contact', '<sip:l@h>'],
        ['WWW-Authenticate', 'Digest realm="a", nonce="b"'],
    ]);

    expect($headers->all('Contact'))->toBe(['"Doe, John" <sip:j@h;a=1,2>', '<sip:k@h>', '<sip:l@h>'])
        ->and($headers->all('WWW-Authenticate'))->toBe(['Digest realm="a", nonce="b"']);
});

it('replaces a header in place and adds new ones at the end', function () {
    $headers = Headers::from(['Via' => 'v1', 'To' => 't', 'From' => 'f'])->with('to', 't2')->with('call-id', 'c');

    expect($headers->lines())->toBe([['Via', 'v1'], ['To', 't2'], ['From', 'f'], ['Call-ID', 'c']]);
});

it('prepends, appends and removes header lines', function () {
    $headers = Headers::from(['Via' => 'second'])->withPrepended('v', 'first')->withAdded('Route', '<sip:r>');

    expect($headers->all('Via'))->toBe(['first', 'second'])
        ->and($headers->without('Via')->lines())->toBe([['Route', '<sip:r>']]);
});

it('writes canonical header names', function (string $name, string $display) {
    expect(Headers::displayName($name))->toBe($display);
})->with([
    ['call-id', 'Call-ID'], ['CSEQ', 'CSeq'], ['www-authenticate', 'WWW-Authenticate'],
    ['sip-etag', 'SIP-ETag'], ['rack', 'RAck'], ['max-forwards', 'Max-Forwards'], ['v', 'Via'],
]);

it('renders each line followed by CRLF', function () {
    expect(Headers::from(['To' => 'a', 'From' => 'b'])->render())->toBe("To: a\r\nFrom: b\r\n");
});
