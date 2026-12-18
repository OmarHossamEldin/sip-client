<?php

use Reneknox\Sip\Auth\Challenge;
use Reneknox\Sip\Auth\DigestAuthenticator;
use Reneknox\Sip\Message\Request;
use Reneknox\Sip\Message\Uri;

function digestOf(string $credentials): array
{
    preg_match_all('/(\w+)=(?:"([^"]*)"|([^,\s]+))/', $credentials, $matches, PREG_SET_ORDER);

    return array_column(array_map(fn (array $m) => [$m[1], ($m[3] ?? '') !== '' ? $m[3] : $m[2]], $matches), 1, 0);
}

function registerRequest(): Request
{
    return Request::create('REGISTER', Uri::parse('sip:pbx.local'))->withBody('');
}

it('computes the RFC 2617 response without qop', function () {
    $challenge = new Challenge(false, 'asterisk', 'n1');
    $digest = digestOf((new DigestAuthenticator('1001', 'secret'))->credentials(registerRequest(), $challenge));

    $ha1 = md5('1001:asterisk:secret');
    $ha2 = md5('REGISTER:sip:pbx.local');

    expect($digest['response'])->toBe(md5("{$ha1}:n1:{$ha2}"))
        ->and($digest)->toHaveKeys(['username', 'realm', 'nonce', 'uri', 'algorithm'])
        ->and($digest)->not->toHaveKey('qop');
});

it('computes the qop=auth response with nonce count and cnonce', function () {
    $challenge = new Challenge(false, 'asterisk', 'n1', qopOptions: ['auth'], opaque: 'op');
    $digest = digestOf((new DigestAuthenticator('1001', 'secret'))->credentials(registerRequest(), $challenge, 'c0ffee'));

    $ha1 = md5('1001:asterisk:secret');
    $ha2 = md5('REGISTER:sip:pbx.local');

    expect($digest['response'])->toBe(md5("{$ha1}:n1:00000001:c0ffee:auth:{$ha2}"))
        ->and($digest['nc'])->toBe('00000001')
        ->and($digest['cnonce'])->toBe('c0ffee')
        ->and($digest['opaque'])->toBe('op');
});

it('counts every use of the same nonce', function () {
    $authenticator = new DigestAuthenticator('1001', 'secret');
    $challenge = new Challenge(false, 'asterisk', 'n1', qopOptions: ['auth']);

    $authenticator->credentials(registerRequest(), $challenge);

    expect(digestOf($authenticator->credentials(registerRequest(), $challenge))['nc'])->toBe('00000002');
});

it('hashes with SHA-256 and the session variant', function () {
    $challenge = new Challenge(false, 'r', 'n', algorithm: 'SHA-256-SESS', qopOptions: ['auth']);
    $digest = digestOf((new DigestAuthenticator('u', 'p'))->credentials(registerRequest(), $challenge, 'cn'));

    $ha1 = hash('sha256', hash('sha256', 'u:r:p').':n:cn');
    $ha2 = hash('sha256', 'REGISTER:sip:pbx.local');

    expect($digest['response'])->toBe(hash('sha256', "{$ha1}:n:00000001:cn:auth:{$ha2}"))
        ->and($digest['algorithm'])->toBe('SHA-256-SESS');
});

it('includes the body hash for auth-int', function () {
    $request = registerRequest()->withBody('hello', 'text/plain');
    $challenge = new Challenge(false, 'r', 'n', qopOptions: ['auth-int']);
    $digest = digestOf((new DigestAuthenticator('u', 'p'))->credentials($request, $challenge, 'cn'));

    $ha2 = md5('REGISTER:sip:pbx.local:'.md5('hello'));

    expect($digest['response'])->toBe(md5(md5('u:r:p').":n:00000001:cn:auth-int:{$ha2}"));
});

it('adds credentials for remembered challenges until they are forgotten', function () {
    $authenticator = new DigestAuthenticator('u', 'p');
    $www = new Challenge(false, 'r', 'n');
    $proxy = new Challenge(true, 'edge', 'm');

    $authenticator->remember($www);
    $authenticator->remember($proxy);
    $authorized = $authenticator->authorizeWithKnownChallenges(registerRequest());

    expect($authorized->hasHeader('Authorization'))->toBeTrue()
        ->and($authorized->hasHeader('Proxy-Authorization'))->toBeTrue();

    $authenticator->forget($www);

    expect($authenticator->authorizeWithKnownChallenges(registerRequest())->hasHeader('Authorization'))->toBeFalse();
});
