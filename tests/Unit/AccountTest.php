<?php

use Reneknox\Sip\Account\Account;

it('fills the domain, port and auth username from the essentials', function () {
    $account = new Account('pbx.local', '1001', 'secret');

    expect($account->port)->toBe(5060)
        ->and($account->domain)->toBe('pbx.local')
        ->and($account->authUsername)->toBe('1001')
        ->and($account->displayName)->toBeNull();
});

it('uses every optional setting', function () {
    $account = new Account('pbx', '1001', 'secret', port: 5070, domain: 'example.com', displayName: 'Desk', authUsername: 'auth1001');

    expect((string) $account->identity())->toBe('"Desk" <sip:1001@example.com>')
        ->and((string) $account->addressOfRecord())->toBe('sip:1001@example.com')
        ->and((string) $account->registrar())->toBe('sip:example.com')
        ->and($account->authUsername)->toBe('auth1001')
        ->and($account->port)->toBe(5070);
});

it('turns what the user dials into a URI in the account domain', function () {
    expect((string) (new Account('pbx', '1001', 's'))->target('1002'))->toBe('sip:1002@pbx');
});
