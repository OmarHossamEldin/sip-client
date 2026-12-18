<?php

use Reneknox\Sip\Message\NameAddress;
use Reneknox\Sip\Message\Uri;

it('parses a quoted display name, the URI and header parameters', function () {
    $address = NameAddress::parse('"Alice \"A\" Smith" <sip:alice@example.com;transport=udp>;tag=1928301774');

    expect($address->displayName)->toBe('Alice "A" Smith')
        ->and($address->uri->user)->toBe('alice')
        ->and($address->uri->parameter('transport'))->toBe('udp')
        ->and($address->tag())->toBe('1928301774');
});

it('parses an unquoted display name', function () {
    expect(NameAddress::parse('Bob <sip:bob@example.com>')->displayName)->toBe('Bob');
});

it('treats parameters after a bare addr-spec as header parameters', function () {
    $address = NameAddress::parse('sip:bob@example.com;tag=abc');

    expect($address->tag())->toBe('abc')->and($address->uri->parameters)->toBe([]);
});

it('renders with the display name quoted and the tag added', function () {
    $address = (new NameAddress(new Uri('1001', 'pbx'), 'Desk "1"'))->withTag('x1');

    expect((string) $address)->toBe('"Desk \"1\"" <sip:1001@pbx>;tag=x1')
        ->and((string) $address->withoutParameters())->toBe('"Desk \"1\"" <sip:1001@pbx>');
});

it('rejects an empty value', function () {
    NameAddress::parse('  ');
})->throws(InvalidArgumentException::class);
