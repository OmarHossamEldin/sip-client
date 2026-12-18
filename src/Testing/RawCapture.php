<?php

namespace Reneknox\Sip\Testing;

use Amp\DeferredFuture;
use Reneknox\Sip\Message\Parser;
use Reneknox\Sip\Message\Response;
use Revolt\EventLoop;

final class RawCapture
{
    /** @var list<string> */
    private array $received = [];

    /** @var DeferredFuture<null> */
    private DeferredFuture $finalResponse;

    public function __construct(
        private readonly ?string $callId,
        private readonly bool $stopAtFinalResponse,
    ) {
        $this->finalResponse = new DeferredFuture;
    }

    public function listener(string $direction, string $data): void
    {
        if ($direction !== 'in' || ($this->callId !== null && RawMessage::callId($data) !== $this->callId)) {
            return;
        }

        $this->received[] = $data;
        $message = Parser::parse($data);
        if ($this->stopAtFinalResponse && $message instanceof Response && $message->status >= 200 && ! $this->finalResponse->isComplete()) {
            $this->finalResponse->complete(null);
        }
    }

    public function wait(float $seconds): void
    {
        if ($seconds <= 0) {
            return;
        }

        $timer = EventLoop::delay($seconds, function (): void {
            if (! $this->finalResponse->isComplete()) {
                $this->finalResponse->complete(null);
            }
        });

        try {
            $this->finalResponse->getFuture()->await();
        } finally {
            EventLoop::cancel($timer);
        }
    }

    /** @return list<string> */
    public function received(): array
    {
        return $this->received;
    }
}
