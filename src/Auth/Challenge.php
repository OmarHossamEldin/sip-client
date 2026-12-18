<?php

namespace Reneknox\Sip\Auth;

use Reneknox\Sip\Message\Headers;
use Reneknox\Sip\Message\Response;

final class Challenge
{
    private const ALGORITHM_PREFERENCE = ['SHA-256', 'SHA-256-SESS', 'MD5', 'MD5-SESS'];

    /** @param list<string> $qopOptions */
    public function __construct(
        public readonly bool $forProxy,
        public readonly string $realm,
        public readonly string $nonce,
        public readonly string $algorithm = 'MD5',
        public readonly array $qopOptions = [],
        public readonly ?string $opaque = null,
        public readonly bool $stale = false,
    ) {}

    public static function fromResponse(Response $response): ?self
    {
        $forProxy = $response->status === 407;
        $headerName = $forProxy ? 'Proxy-Authenticate' : 'WWW-Authenticate';

        $challenges = array_values(array_filter(array_map(
            fn (string $value) => self::parse($value, $forProxy),
            $response->headerValues($headerName),
        )));

        usort($challenges, fn (self $a, self $b) => $a->preference() <=> $b->preference());

        return $challenges[0] ?? null;
    }

    public static function parse(string $header, bool $forProxy): ?self
    {
        if (! preg_match('/^\s*Digest\s+(.*)$/is', $header, $matches)) {
            return null;
        }

        $parameters = self::parameters($matches[1]);
        $algorithm = strtoupper($parameters['algorithm'] ?? 'MD5');
        if (! isset($parameters['nonce']) || ! in_array($algorithm, self::ALGORITHM_PREFERENCE, true)) {
            return null;
        }

        return new self(
            forProxy: $forProxy,
            realm: $parameters['realm'] ?? '',
            nonce: $parameters['nonce'],
            algorithm: $algorithm,
            qopOptions: array_values(array_filter(array_map(
                fn (string $qop) => strtolower(trim($qop)),
                explode(',', $parameters['qop'] ?? ''),
            ))),
            opaque: $parameters['opaque'] ?? null,
            stale: strtolower($parameters['stale'] ?? '') === 'true',
        );
    }

    public function authorizationHeader(): string
    {
        return $this->forProxy ? 'Proxy-Authorization' : 'Authorization';
    }

    public function qop(): ?string
    {
        return match (true) {
            in_array('auth', $this->qopOptions, true) => 'auth',
            in_array('auth-int', $this->qopOptions, true) => 'auth-int',
            default => null,
        };
    }

    private function preference(): int
    {
        return (int) array_search($this->algorithm, self::ALGORITHM_PREFERENCE, true);
    }

    /** @return array<string, string> */
    private static function parameters(string $value): array
    {
        $parameters = [];
        foreach (Headers::splitOnTopLevelCommas($value) as $pair) {
            if (! str_contains($pair, '=')) {
                continue;
            }

            [$name, $raw] = explode('=', $pair, 2);
            $raw = trim($raw);
            $parameters[strtolower(trim($name))] = str_starts_with($raw, '"') && str_ends_with($raw, '"') && strlen($raw) >= 2
                ? stripcslashes(substr($raw, 1, -1))
                : $raw;
        }

        return $parameters;
    }
}
