<?php

namespace Reneknox\Sip\UserAgent;

use Reneknox\Sip\Account\Account;
use Reneknox\Sip\Message\NameAddress;
use Reneknox\Sip\Message\Uri;
use Reneknox\Sip\Message\Via;
use Reneknox\Sip\Transport\Enums\Protocol;
use Reneknox\Sip\Transport\Transport;

/**
 * Where this user agent can be reached, and the identifiers it mints for new messages.
 */
final class LocalEndpoint
{
    public function __construct(
        private readonly Account $account,
        private readonly Transport $transport,
    ) {}

    public function host(): string
    {
        return $this->transport->localHost();
    }

    public function port(): int
    {
        return $this->transport->localPort();
    }

    public function protocol(): Protocol
    {
        return $this->transport->protocol();
    }

    public function contact(): NameAddress
    {
        $transport = $this->protocol()->uriParameter();
        $parameters = $transport === null ? [] : ['transport' => $transport];

        return new NameAddress(new Uri($this->account->username, $this->host(), $this->port(), $parameters));
    }

    public function newVia(): Via
    {
        return Via::create($this->host(), $this->port(), Via::newBranch(), $this->protocol()->value);
    }

    public function newTag(): string
    {
        return bin2hex(random_bytes(8));
    }

    public function newCallId(): string
    {
        return bin2hex(random_bytes(16)).'@'.$this->host();
    }
}
