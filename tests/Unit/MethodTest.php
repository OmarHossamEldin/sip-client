<?php

use Reneknox\Sip\Message\Enums\Method;

it('knows every method a SIP user agent uses', function () {
    expect(Method::names())->toBe([
        'INVITE', 'ACK', 'BYE', 'CANCEL', 'REGISTER', 'OPTIONS', 'PRACK',
        'SUBSCRIBE', 'NOTIFY', 'PUBLISH', 'INFO', 'REFER', 'MESSAGE', 'UPDATE',
    ]);
});

it('puts a Contact only on methods that need one', function () {
    $withContact = array_map(fn (Method $method) => $method->value, array_filter(Method::cases(), fn (Method $method) => $method->carriesContact()));

    expect(array_values($withContact))->toBe(['INVITE', 'REGISTER', 'SUBSCRIBE', 'NOTIFY', 'REFER', 'UPDATE']);
});

it('does not use a new CSeq number for ACK and CANCEL', function () {
    expect(Method::ACK->consumesSequenceNumber())->toBeFalse()
        ->and(Method::CANCEL->consumesSequenceNumber())->toBeFalse()
        ->and(Method::BYE->consumesSequenceNumber())->toBeTrue();
});
