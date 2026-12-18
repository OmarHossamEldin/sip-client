<?php

namespace Reneknox\Sip\Testing;

use Reneknox\Sip\Call\Call;
use Reneknox\Sip\Client\Client;
use Reneknox\Sip\Message\Response;
use Reneknox\Sip\Transaction\ClientTransaction;

/**
 * Hooks into clients and times every transaction and call they make into a Statistics.
 */
final class StatisticsRecorder
{
    public function __construct(private readonly Statistics $statistics) {}

    public function watch(Client $client): void
    {
        $client->userAgent()->transactions()->onClientTransaction($this->watchTransaction(...));
        $client->onCall($this->watchCall(...));
    }

    private function watchTransaction(ClientTransaction $transaction): void
    {
        if (! $this->statistics->isRecording()) {
            return;
        }

        $started = Clock::now();
        $firstResponse = null;
        $transaction->onProvisional(function () use (&$firstResponse, $started): void {
            $firstResponse ??= Clock::now() - $started;
        });
        $transaction->onFinal(function (Response $response) use (&$firstResponse, $started, $transaction): void {
            $seconds = Clock::now() - $started;
            $this->statistics->recordRequest(
                $transaction->request->method,
                $response->status,
                $started,
                $seconds,
                $firstResponse ?? $seconds,
                $transaction->failedLocally(),
            );
        });
    }

    private function watchCall(Call $call): void
    {
        if (! $this->statistics->isRecording()) {
            return;
        }

        $timer = new CallTimer($call, Clock::now());
        $this->statistics->recordCall($timer);
        $call->onRinging(function () use ($timer): void {
            $timer->ringingAt ??= Clock::now();
        });
        $call->onAnswered(function () use ($timer): void {
            $timer->answeredAt ??= Clock::now();
        });
        $call->onEnded(function () use ($timer): void {
            $timer->endedAt ??= Clock::now();
        });
    }
}
