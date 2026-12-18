<?php

use Reneknox\Sip\Message\Response;
use Reneknox\Sip\Registration\Enums\RegistrationStatus;
use Tests\Support\ScriptedPbx;

it('registers after answering the digest challenge', function () {
    [$client, $pbx] = clientWithPbx();

    $registration = $client->register(expires: 600);
    [$first, $second] = $pbx->receivedRequests('REGISTER');

    expect($registration->status())->toBe(RegistrationStatus::Registered)
        ->and($registration->expires())->toBe(300)
        ->and($first->hasHeader('Authorization'))->toBeFalse()
        ->and($second->header('Authorization'))->toContain('username="1001"')->toContain('realm="asterisk"')
        ->and((string) $second->contact())->toBe('<sip:1001@192.0.2.10:5062>')
        ->and($second->header('Expires'))->toBe('600')
        ->and($second->cseq()->number)->toBe($first->cseq()->number + 1)
        ->and($second->branch())->not->toBe($first->branch());
});

it('keeps one Call-ID and a growing CSeq for every REGISTER of the binding (RFC 3261 10.2)', function () {
    [$client, $pbx] = clientWithPbx();

    $client->register();
    $client->registration()->refresh();
    $client->unregister();

    $registers = $pbx->receivedRequests('REGISTER');
    $sequences = array_map(fn ($r) => $r->cseq()->number, $registers);

    expect(array_unique(array_map(fn ($r) => $r->callId(), $registers)))->toHaveCount(1)
        ->and($sequences)->toBe([1, 2, 3, 4]);
});

it('retries with Min-Expires when the interval is too brief (423)', function () {
    [$client, $pbx] = clientWithPbx(fn (ScriptedPbx $pbx) => $pbx->minimumExpires = 120);
    $pbx->registerExpires = 3600;

    $registration = $client->register(expires: 60);

    expect($registration->isRegistered())->toBeTrue()
        ->and(array_map(fn ($r) => $r->header('Expires'), $pbx->receivedRequests('REGISTER')))->toBe(['60', '60', '120'])
        ->and($registration->expires())->toBe(120);
});

it('refreshes the registration before it expires', function () {
    [$client, $pbx] = clientWithPbx(fn (ScriptedPbx $pbx) => $pbx->registerExpires = 1);

    $client->register();
    settle(0.7);

    expect($pbx->receivedRequests('REGISTER'))->toHaveCount(3);
});

it('unregisters its own binding with Expires 0', function () {
    [$client, $pbx] = clientWithPbx();
    $client->register();

    expect($client->unregister())->toBeTrue()
        ->and($client->registration()->status())->toBe(RegistrationStatus::Unregistered);

    $last = array_slice($pbx->receivedRequests('REGISTER'), -1)[0];

    expect($last->header('Expires'))->toBe('0')->and((string) $last->contact())->toBe('<sip:1001@192.0.2.10:5062>');
});

it('removes every binding with Contact * (RFC 3261 10.2.2)', function () {
    [$client, $pbx] = clientWithPbx();

    expect($client->unregisterAll())->toBeTrue();

    $last = array_slice($pbx->receivedRequests('REGISTER'), -1)[0];

    expect($last->header('Contact'))->toBe('*')->and($last->header('Expires'))->toBe('0');
});

it('lists the current bindings with a REGISTER without Contact', function () {
    [$client, $pbx] = clientWithPbx();
    $pbx->on('REGISTER', function ($request, ScriptedPbx $pbx) {
        $pbx->respond($request, 200, ['Contact' => ['<sip:1001@192.0.2.10:5062>;expires=120', '<sip:1001@198.51.100.4>;expires=30']]);
    });

    $bindings = $client->bindings();

    expect(array_map('strval', $bindings))->toBe(['<sip:1001@192.0.2.10:5062>;expires=120', '<sip:1001@198.51.100.4>;expires=30'])
        ->and($pbx->receivedRequests('REGISTER')[0]->hasHeader('Contact'))->toBeFalse();
});

it('fails when the registrar refuses', function () {
    [$client, $pbx] = clientWithPbx();
    $pbx->on('REGISTER', fn ($request, ScriptedPbx $pbx) => $pbx->respond($request, 403));

    $registration = $client->register();

    expect($registration->status())->toBe(RegistrationStatus::Failed)
        ->and($registration->lastResponse()?->status)->toBe(403);
});

it('stops after the same realm rejects the credentials twice (RFC 3261 22.2)', function () {
    [$client, $pbx] = clientWithPbx();
    $pbx->on('REGISTER', fn ($request, ScriptedPbx $pbx) => $pbx->respond($request, 401, ['WWW-Authenticate' => 'Digest realm="asterisk", nonce="n"']));

    expect($client->register()->status())->toBe(RegistrationStatus::Failed)
        ->and($pbx->receivedRequests('REGISTER'))->toHaveCount(2);
});

it('tries again when the server says the nonce was stale', function () {
    [$client, $pbx] = clientWithPbx();
    $attempt = 0;
    $pbx->on('REGISTER', function ($request, ScriptedPbx $pbx) use (&$attempt) {
        $attempt++;
        $attempt < 3
            ? $pbx->respond($request, 401, ['WWW-Authenticate' => 'Digest realm="asterisk", nonce="n'.$attempt.'"'.($attempt === 2 ? ', stale=true' : '')])
            : $pbx->respond($request, 200);
    });

    expect($client->register()->isRegistered())->toBeTrue()->and($attempt)->toBe(3);
});

it('reuses the last challenge so later requests are not challenged again', function () {
    [$client, $pbx] = clientWithPbx();
    $client->register();

    expect($client->ping())->toBeInstanceOf(Response::class)
        ->and($pbx->receivedMethods())->toBe(['REGISTER', 'REGISTER', 'OPTIONS'])
        ->and($pbx->receivedRequests('OPTIONS')[0]->hasHeader('Authorization'))->toBeTrue();
});
