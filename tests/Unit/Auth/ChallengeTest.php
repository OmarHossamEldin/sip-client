<?php

use Reneknox\Sip\Auth\Challenge;
use Reneknox\Sip\Message\Response;

function challengeResponse(int $status, array $challenges): Response
{
    $response = Response::for(sampleInvite(), $status, 't');

    return $response->withHeaderValues($status === 407 ? 'Proxy-Authenticate' : 'WWW-Authenticate', $challenges);
}

it('parses every digest parameter', function () {
    $challenge = Challenge::parse('Digest realm="asterisk", nonce="abc", opaque="xyz", algorithm=md5, qop="auth,auth-int", stale=TRUE', false);

    expect($challenge->realm)->toBe('asterisk')
        ->and($challenge->nonce)->toBe('abc')
        ->and($challenge->opaque)->toBe('xyz')
        ->and($challenge->algorithm)->toBe('MD5')
        ->and($challenge->qopOptions)->toBe(['auth', 'auth-int'])
        ->and($challenge->qop())->toBe('auth')
        ->and($challenge->stale)->toBeTrue()
        ->and($challenge->authorizationHeader())->toBe('Authorization');
});

it('answers a 407 with Proxy-Authorization', function () {
    $challenge = Challenge::fromResponse(challengeResponse(407, ['Digest realm="proxy", nonce="n"']));

    expect($challenge->forProxy)->toBeTrue()->and($challenge->authorizationHeader())->toBe('Proxy-Authorization');
});

it('prefers SHA-256 over MD5 when the server offers both (RFC 8760)', function () {
    $challenge = Challenge::fromResponse(challengeResponse(401, [
        'Digest realm="r", nonce="md5", algorithm=MD5',
        'Digest realm="r", nonce="sha", algorithm=SHA-256',
    ]));

    expect($challenge->algorithm)->toBe('SHA-256')->and($challenge->nonce)->toBe('sha');
});

it('ignores non-digest schemes, unknown algorithms and challenges without a nonce', function (string $header) {
    expect(Challenge::parse($header, false))->toBeNull();
})->with([
    ['Basic realm="r"'],
    ['Digest realm="r", nonce="n", algorithm=SHA-512-256'],
    ['Digest realm="r"'],
]);

it('chooses auth-int only when auth is not offered', function () {
    expect(Challenge::parse('Digest realm="r", nonce="n", qop="auth-int"', false)->qop())->toBe('auth-int')
        ->and(Challenge::parse('Digest realm="r", nonce="n"', false)->qop())->toBeNull();
});
