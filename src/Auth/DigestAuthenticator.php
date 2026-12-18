<?php

namespace Reneknox\Sip\Auth;

use Reneknox\Sip\Message\Request;

final class DigestAuthenticator
{
    /** @var array<string, int> */
    private array $nonceCounts = [];

    /** @var array<string, Challenge> */
    private array $knownChallenges = [];

    public function __construct(
        private readonly string $username,
        private readonly string $password,
    ) {}

    public function remember(Challenge $challenge): void
    {
        $this->knownChallenges[$this->challengeKey($challenge)] = $challenge;
    }

    public function forget(Challenge $challenge): void
    {
        unset($this->knownChallenges[$this->challengeKey($challenge)]);
    }

    public function authorizeWithKnownChallenges(Request $request): Request
    {
        foreach ($this->knownChallenges as $challenge) {
            $request = $this->authorize($request, $challenge);
        }

        return $request;
    }

    public function authorize(Request $request, Challenge $challenge, ?string $cnonce = null): Request
    {
        return $request->withHeader($challenge->authorizationHeader(), $this->credentials($request, $challenge, $cnonce));
    }

    public function credentials(Request $request, Challenge $challenge, ?string $cnonce = null): string
    {
        $uri = (string) $request->uri;
        $qop = $challenge->qop();
        $cnonce ??= bin2hex(random_bytes(16));
        $nonceCount = sprintf('%08x', $this->nextNonceCount($challenge->nonce));

        $ha1 = $this->hash($challenge, "{$this->username}:{$challenge->realm}:{$this->password}");
        if (str_ends_with($challenge->algorithm, '-SESS')) {
            $ha1 = $this->hash($challenge, "{$ha1}:{$challenge->nonce}:{$cnonce}");
        }

        $ha2 = $qop === 'auth-int'
            ? $this->hash($challenge, "{$request->method}:{$uri}:".$this->hash($challenge, $request->body))
            : $this->hash($challenge, "{$request->method}:{$uri}");

        $response = $qop === null
            ? $this->hash($challenge, "{$ha1}:{$challenge->nonce}:{$ha2}")
            : $this->hash($challenge, "{$ha1}:{$challenge->nonce}:{$nonceCount}:{$cnonce}:{$qop}:{$ha2}");

        $parameters = [
            'username' => $this->quote($this->username),
            'realm' => $this->quote($challenge->realm),
            'nonce' => $this->quote($challenge->nonce),
            'uri' => $this->quote($uri),
            'response' => $this->quote($response),
            'algorithm' => $challenge->algorithm,
        ];

        if ($qop !== null) {
            $parameters += ['qop' => $qop, 'nc' => $nonceCount, 'cnonce' => $this->quote($cnonce)];
        }

        if ($challenge->opaque !== null) {
            $parameters['opaque'] = $this->quote($challenge->opaque);
        }

        return 'Digest '.implode(', ', array_map(
            fn (string $name, string $value) => "{$name}={$value}",
            array_keys($parameters),
            $parameters,
        ));
    }

    private function nextNonceCount(string $nonce): int
    {
        return $this->nonceCounts[$nonce] = ($this->nonceCounts[$nonce] ?? 0) + 1;
    }

    private function hash(Challenge $challenge, string $data): string
    {
        return str_starts_with($challenge->algorithm, 'SHA-256') ? hash('sha256', $data) : md5($data);
    }

    private function quote(string $value): string
    {
        return '"'.addcslashes($value, '"\\').'"';
    }

    private function challengeKey(Challenge $challenge): string
    {
        return ($challenge->forProxy ? 'proxy:' : 'www:').$challenge->realm;
    }
}
