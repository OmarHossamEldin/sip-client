<?php

namespace Reneknox\Sip\Testing;

use Reneknox\Sip\Message\Via;
use Reneknox\Sip\UserAgent\UserAgent;

/**
 * Sends a hand-written SIP message template through a user agent and captures what comes back.
 */
final class RawSender
{
    public function __construct(private readonly UserAgent $agent) {}

    public function send(
        string $message,
        float $waitFor = 2.0,
        bool $untilFinalResponse = true,
        bool $tidy = true,
        ?string $host = null,
        ?int $port = null,
    ): RawExchange {
        $account = $this->agent->account;
        $endpoint = $this->agent->endpoint();
        $host ??= $account->host;
        $port ??= $account->port;

        $data = RawMessage::fill($message, [
            'local_ip' => $endpoint->host(),
            'local_port' => (string) $endpoint->port(),
            'remote_ip' => $host,
            'remote_port' => (string) $port,
            'transport' => $endpoint->protocol()->value,
            'username' => $account->username,
            'domain' => $account->domain,
            'branch' => Via::newBranch(),
            'call_id' => $endpoint->newCallId(),
            'tag' => $endpoint->newTag(),
        ], $tidy);

        $capture = new RawCapture(RawMessage::callId($data), $untilFinalResponse);
        $transactions = $this->agent->transactions();
        $listener = $capture->listener(...);
        $transactions->onTrace($listener);

        try {
            $transactions->sendRaw($data, $host, $port);
            $capture->wait($waitFor);
        } finally {
            $transactions->removeTraceListener($listener);
        }

        return new RawExchange($data, $capture->received());
    }
}
