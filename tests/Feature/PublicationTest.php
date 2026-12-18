<?php

use Tests\Support\ScriptedPbx;

it('publishes state and remembers the entity tag (RFC 3903)', function () {
    [$client, $pbx] = clientWithPbx();

    $publication = $client->publish('presence', '<presence/>', 'application/pidf+xml', expires: 600);
    $publish = $pbx->receivedRequests('PUBLISH')[1];

    expect($publication->isPublished())->toBeTrue()
        ->and($publication->entityTag())->toStartWith('etag')
        ->and($publish->header('Event'))->toBe('presence')
        ->and($publish->header('Expires'))->toBe('600')
        ->and($publish->body)->toBe('<presence/>')
        ->and($publish->hasHeader('SIP-If-Match'))->toBeFalse();
});

it('refreshes without a body, modifies and removes with SIP-If-Match', function () {
    [$client, $pbx] = clientWithPbx();
    $publication = $client->publish('presence', '<a/>', 'application/pidf+xml');

    $publication->refresh();
    $etagAfterRefresh = $publication->entityTag();
    $publication->modify('<b/>');
    $etagAfterModify = $publication->entityTag();
    $publication->remove();

    [, , $refresh, $modify, $remove] = $pbx->receivedRequests('PUBLISH');

    expect($refresh->body)->toBe('')
        ->and($refresh->hasHeader('SIP-If-Match'))->toBeTrue()
        ->and($modify->body)->toBe('<b/>')
        ->and($modify->header('SIP-If-Match'))->toBe($etagAfterRefresh)
        ->and($remove->header('Expires'))->toBe('0')
        ->and($remove->header('SIP-If-Match'))->toBe($etagAfterModify)
        ->and($publication->isPublished())->toBeFalse();
});

it('publishes the full state again when the entity tag expired (412)', function () {
    [$client, $pbx] = clientWithPbx();
    $publication = $client->publish('presence', '<a/>', 'application/pidf+xml');
    $pbx->on('PUBLISH', function ($request, ScriptedPbx $pbx) {
        $request->hasHeader('SIP-If-Match')
            ? $pbx->respond($request, 412)
            : $pbx->respond($request, 200, ['SIP-ETag' => 'fresh', 'Expires' => '3600']);
    });

    expect($publication->refresh())->toBeTrue()
        ->and($publication->entityTag())->toBe('fresh')
        ->and(array_slice($pbx->receivedRequests('PUBLISH'), -1)[0]->body)->toBe('<a/>');
});
