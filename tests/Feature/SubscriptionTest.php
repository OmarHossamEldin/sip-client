<?php

use Reneknox\Sip\Message\Request;
use Reneknox\Sip\Subscription\Enums\SubscriptionStatus;
use Reneknox\Sip\Subscription\Subscription;
use Tests\Support\ScriptedPbx;

it('subscribes and receives the NOTIFY that follows (RFC 6665)', function () {
    [$client, $pbx, $transport] = clientWithPbx();
    $notifications = [];

    $subscription = $client->subscribe('1002', 'presence', expires: 600, accept: 'application/pidf+xml', onNotify: function (Subscription $subscription, Request $notify) use (&$notifications) {
        $notifications[] = $notify->body;
    });
    settle(0.005);
    $subscribe = $pbx->receivedRequests('SUBSCRIBE')[1];

    expect($subscription->status())->toBe(SubscriptionStatus::Active)
        ->and($subscribe->header('Event'))->toBe('presence')
        ->and($subscribe->header('Expires'))->toBe('600')
        ->and($subscribe->header('Accept'))->toBe('application/pidf+xml')
        ->and($notifications)->toBe(['<status/>'])
        ->and($transport->sentStatuses())->toBe([200])
        ->and($subscription->dialog()?->remoteTag())->toBe($pbx->toTagFor($subscribe));
});

it('accepts a NOTIFY that overtakes the 2xx', function () {
    [$client, $pbx, $transport] = clientWithPbx(fn ($pbx) => $pbx->challenges = false);
    $pbx->on('SUBSCRIBE', function (Request $subscribe, ScriptedPbx $pbx) {
        $pbx->sendInDialog($subscribe, 'NOTIFY', ['Event' => 'presence', 'Subscription-State' => 'pending;expires=600']);
        $pbx->respondLater(0.01, $subscribe, 202, ['Expires' => '600']);
    });

    $subscription = $client->subscribe('1002', 'presence');

    expect($subscription->status())->toBe(SubscriptionStatus::Pending)
        ->and($transport->sentStatuses())->not->toBeEmpty()->each->toBe(200)
        ->and($subscription->dialog())->not->toBeNull();
});

it('refreshes inside the dialog and unsubscribes with Expires 0', function () {
    [$client, $pbx, $transport] = clientWithPbx();
    $subscription = $client->subscribe('1002', 'presence');
    settle(0.005);

    expect($subscription->refresh(1200))->toBeTrue()
        ->and($subscription->unsubscribe())->toBeTrue();
    settle(0.005);

    [, , $refresh, $unsubscribe] = $pbx->receivedRequests('SUBSCRIBE');

    expect($refresh->to()->tag())->not->toBeNull()
        ->and($refresh->header('Expires'))->toBe('1200')
        ->and($unsubscribe->header('Expires'))->toBe('0')
        ->and($subscription->status())->toBe(SubscriptionStatus::Terminated)
        ->and($subscription->terminationReason())->toBe('unsubscribed')
        ->and($transport->sentStatuses())->toBe([200, 200, 200]);
});

it('ends when the notifier terminates the subscription', function () {
    [$client, $pbx] = clientWithPbx();
    $subscription = $client->subscribe('1002', 'presence');
    settle(0.005);

    $pbx->sendInDialog($pbx->receivedRequests('SUBSCRIBE')[1], 'NOTIFY', ['Event' => 'presence', 'Subscription-State' => 'terminated;reason=rejected']);
    settle(0.005);

    expect($subscription->status())->toBe(SubscriptionStatus::Terminated)
        ->and($subscription->terminationReason())->toBe('rejected')
        ->and($subscription->refresh())->toBeFalse();
});

it('fails when the event package is not supported (489)', function () {
    [$client, $pbx] = clientWithPbx();
    $pbx->on('SUBSCRIBE', fn ($request, ScriptedPbx $pbx) => $pbx->respond($request, 489));

    $subscription = $client->subscribe('1002', 'unknown-event');

    expect($subscription->status())->toBe(SubscriptionStatus::Terminated)
        ->and($subscription->terminationReason())->toBe('489');
});
