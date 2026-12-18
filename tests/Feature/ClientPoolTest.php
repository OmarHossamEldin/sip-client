<?php

use Reneknox\Sip\Account\Account;
use Reneknox\Sip\Account\AccountList;
use Reneknox\Sip\Client\ClientPool;
use Reneknox\Sip\Testing\LoadTest;
use Tests\Support\FakeTransport;
use Tests\Support\ScriptedPbx;

/** @return array{ClientPool, array<string, ScriptedPbx>} */
function poolWithPbxs(int $size): array
{
    $pbxs = [];
    $pool = ClientPool::connect(
        AccountList::range(ScriptedPbx::HOST, 2001, 2000 + $size, 'secret'),
        timers: fastTimers(),
        transport: function (Account $account) use (&$pbxs) {
            $transport = new FakeTransport;
            $pbxs[$account->username] = new ScriptedPbx($transport);

            return $transport;
        },
    );

    return [$pool, $pbxs];
}

it('registers many accounts at once', function () {
    [$pool, $pbxs] = poolWithPbxs(5);

    $results = $pool->registerAll(expires: 120, concurrency: 2);

    expect($pool)->toHaveCount(5)
        ->and($results)->toBe(['2001' => true, '2002' => true, '2003' => true, '2004' => true, '2005' => true])
        ->and($pool->registered())->toHaveCount(5)
        ->and($pbxs['2003']->receivedRequests('REGISTER')[0]->from()->uri->user)->toBe('2003');
});

it('reports the accounts that could not register', function () {
    [$pool, $pbxs] = poolWithPbxs(2);
    $pbxs['2002']->on('REGISTER', fn ($request, $pbx) => $pbx->respond($request, 403));

    expect($pool->registerAll())->toBe(['2001' => true, '2002' => false])
        ->and($pool->registered())->toHaveCount(1);
});

it('finds a client by username and unregisters everyone', function () {
    [$pool] = poolWithPbxs(3);
    $pool->registerAll();

    $pool->unregisterAll();

    expect($pool->client('2002')->account()->username)->toBe('2002')
        ->and($pool->registered())->toBe([])
        ->and(iterator_to_array($pool))->toHaveKeys(['2001', '2002', '2003']);

    $pool->close();
});

it('refuses an unknown username', function () {
    [$pool] = poolWithPbxs(1);

    $pool->client('9999');
})->throws(InvalidArgumentException::class);

it('spreads a load test across every account in the pool', function () {
    [$pool, $pbxs] = poolWithPbxs(3);

    $statistics = (new LoadTest($pool, total: 6, concurrency: 3))->calls('1002', holdFor: 0.01);

    expect($statistics->answeredCalls())->toBe(6)
        ->and(array_map(fn (ScriptedPbx $pbx) => count($pbx->receivedRequests('BYE')), $pbxs))->toBe(['2001' => 2, '2002' => 2, '2003' => 2]);
});
