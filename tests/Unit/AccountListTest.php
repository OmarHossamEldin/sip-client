<?php

use Reneknox\Sip\Account\AccountList;

function csvFile(string $contents): string
{
    $path = tempnam(sys_get_temp_dir(), 'accounts');
    file_put_contents($path, $contents);

    return $path;
}

it('reads accounts from a CSV file with a header row', function () {
    $accounts = AccountList::fromCsv(csvFile("username,password,Display Name,port\n# a comment\n2001,one,Alice,5070\n\n2002,two,,\n"), host: 'pbx.lab');

    expect($accounts)->toHaveCount(2)
        ->and($accounts[0]->username)->toBe('2001')
        ->and($accounts[0]->password)->toBe('one')
        ->and($accounts[0]->displayName)->toBe('Alice')
        ->and($accounts[0]->port)->toBe(5070)
        ->and($accounts[0]->host)->toBe('pbx.lab')
        ->and($accounts[1]->displayName)->toBeNull()
        ->and($accounts[1]->port)->toBe(5060);
});

it('takes the host and password from the file when given, or the defaults otherwise', function () {
    $accounts = AccountList::fromCsv(csvFile("host;username;password\nother.lab;3001;\n"), host: 'pbx.lab', password: 'shared', separator: ';');

    expect($accounts[0]->host)->toBe('other.lab')->and($accounts[0]->password)->toBe('shared');
});

it('needs a username column', function () {
    AccountList::fromCsv(csvFile("user,password\n2001,x\n"), host: 'pbx');
})->throws(InvalidArgumentException::class, 'username column');

it('needs a host from somewhere', function () {
    AccountList::fromCsv(csvFile("username\n2001\n"));
})->throws(InvalidArgumentException::class, 'without a host');

it('reports a file it cannot read', function () {
    AccountList::fromCsv(sys_get_temp_dir().'/does-not-exist-'.uniqid().'.csv');
})->throws(RuntimeException::class);

it('makes a range of numbered extensions', function () {
    $accounts = AccountList::range('pbx.lab', 2000, 2002, fn (string $username) => "pw{$username}");

    expect(array_map(fn ($account) => $account->username, $accounts))->toBe(['2000', '2001', '2002'])
        ->and($accounts[2]->password)->toBe('pw2002');
});
