<?php

namespace Reneknox\Sip\Publication;

use Reneknox\Sip\Behaviour\PublishBehaviour;
use Reneknox\Sip\UserAgent\UserAgent;
use Revolt\EventLoop;

final class Publication
{
    private ?string $entityTag = null;

    private ?string $refreshTimer = null;

    public function __construct(
        private readonly UserAgent $agent,
        public readonly string $event,
        private string $body,
        private string $contentType,
        private int $expires = 3600,
    ) {}

    public function entityTag(): ?string
    {
        return $this->entityTag;
    }

    public function isPublished(): bool
    {
        return $this->entityTag !== null;
    }

    public function publish(): bool
    {
        return $this->send($this->body, null);
    }

    public function modify(string $body, ?string $contentType = null): bool
    {
        $this->body = $body;
        $this->contentType = $contentType ?? $this->contentType;

        return $this->send($body, $this->entityTag);
    }

    public function refresh(): bool
    {
        if ($this->entityTag === null) {
            return $this->publish();
        }

        if ($this->send('', $this->entityTag)) {
            return true;
        }

        return $this->publish();
    }

    public function remove(): bool
    {
        $this->stopRefreshing();
        if ($this->entityTag === null) {
            return false;
        }

        $request = $this->agent->behaviour(PublishBehaviour::class)->request($this->event, 0, $this->entityTag);
        $this->entityTag = null;

        return $this->agent->send($request)->succeeded();
    }

    private function send(string $body, ?string $entityTag): bool
    {
        $request = $this->agent->behaviour(PublishBehaviour::class)->request($this->event, $this->expires, $entityTag, $body, $body === '' ? null : $this->contentType);
        $exchange = $this->agent->send($request);

        if ($exchange->response->status === 423 && $exchange->response->hasHeader('Min-Expires')) {
            $this->expires = (int) $exchange->response->header('Min-Expires');

            return $this->send($body, $entityTag);
        }

        if (! $exchange->succeeded()) {
            if ($exchange->response->status === 412) {
                $this->entityTag = null;
            }

            return false;
        }

        $this->entityTag = $exchange->response->header('SIP-ETag') ?? $this->entityTag;
        $expires = $exchange->response->header('Expires');
        $this->scheduleRefresh($expires === null ? $this->expires : (int) $expires);

        return true;
    }

    private function scheduleRefresh(int $expires): void
    {
        $this->stopRefreshing();
        if ($expires <= 0) {
            return;
        }

        $this->refreshTimer = EventLoop::unreference(EventLoop::delay(max(1, $expires * 0.9), function (): void {
            $this->refreshTimer = null;
            $this->agent->events()->defer(fn () => $this->refresh());
        }));
    }

    private function stopRefreshing(): void
    {
        if ($this->refreshTimer !== null) {
            EventLoop::cancel($this->refreshTimer);
            $this->refreshTimer = null;
        }
    }
}
