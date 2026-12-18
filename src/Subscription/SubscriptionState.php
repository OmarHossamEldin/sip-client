<?php

namespace Reneknox\Sip\Subscription;

use Reneknox\Sip\Message\Parameters;

/**
 * A parsed Subscription-State header (RFC 6665 8.2.3).
 */
final class SubscriptionState
{
    public function __construct(
        public readonly string $value,
        public readonly ?string $reason = null,
        public readonly ?int $expires = null,
    ) {}

    public static function parse(string $header): self
    {
        [$value, $parameters] = array_pad(explode(';', $header, 2), 2, '');
        $parameters = Parameters::parse($parameters === '' ? '' : ';'.$parameters);

        return new self(
            strtolower(trim($value)),
            $parameters['reason'] ?? null,
            isset($parameters['expires']) ? (int) $parameters['expires'] : null,
        );
    }
}
