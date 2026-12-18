<?php

namespace Reneknox\Sip\Account;

use Reneknox\Sip\Message\NameAddress;
use Reneknox\Sip\Message\Uri;

final class Account
{
    public readonly string $domain;

    public readonly string $authUsername;

    public function __construct(
        public readonly string $host,
        public readonly string $username,
        public readonly string $password,
        public readonly int $port = 5060,
        ?string $domain = null,
        public readonly ?string $displayName = null,
        ?string $authUsername = null,
    ) {
        $this->domain = $domain ?? $host;
        $this->authUsername = $authUsername ?? $username;
    }

    public function addressOfRecord(): Uri
    {
        return new Uri($this->username, $this->domain);
    }

    public function identity(): NameAddress
    {
        return new NameAddress($this->addressOfRecord(), $this->displayName);
    }

    public function registrar(): Uri
    {
        return new Uri(null, $this->domain);
    }

    public function target(string $target): Uri
    {
        return Uri::forTarget($target, $this->domain);
    }
}
