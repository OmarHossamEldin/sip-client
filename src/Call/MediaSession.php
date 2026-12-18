<?php

namespace Reneknox\Sip\Call;

use Reneknox\Sip\Message\SessionDescription;

/**
 * The offer/answer state of a call: what we last offered and what the other side last described.
 */
final class MediaSession
{
    private SessionDescription $local;

    private ?string $remote = null;

    public function __construct(string $localHost)
    {
        $this->local = new SessionDescription(
            ip: $localHost,
            rtpPort: random_int(5000, 9999) * 2,
            username: '-',
            sessionId: random_int(1, PHP_INT_MAX >> 1),
        );
    }

    public function local(): SessionDescription
    {
        return $this->local;
    }

    public function remote(): ?string
    {
        return $this->remote;
    }

    /** Remembers the remote description carried in a message body, if it has one. */
    public function receive(string $body): void
    {
        if ($body !== '') {
            $this->remote = $body;
        }
    }

    /** Moves to a new version of the local description with the given media direction, and returns it. */
    public function renegotiate(string $direction): SessionDescription
    {
        return $this->local = $this->local->nextVersion($direction);
    }
}
