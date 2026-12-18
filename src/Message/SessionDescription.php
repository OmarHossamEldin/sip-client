<?php

namespace Reneknox\Sip\Message;

final class SessionDescription
{
    public const CONTENT_TYPE = 'application/sdp';

    public const SEND_RECEIVE = 'sendrecv';

    public const SEND_ONLY = 'sendonly';

    public function __construct(
        public readonly string $ip,
        public readonly int $rtpPort,
        public readonly string $username,
        public readonly int $sessionId,
        public readonly int $version = 1,
        public readonly string $direction = self::SEND_RECEIVE,
    ) {}

    public function nextVersion(string $direction = self::SEND_RECEIVE): self
    {
        return new self($this->ip, $this->rtpPort, $this->username, $this->sessionId, $this->version + 1, $direction);
    }

    public static function directionOf(string $sdp): string
    {
        return preg_match('/^a=(sendrecv|sendonly|recvonly|inactive)\s*$/m', $sdp, $matches) ? $matches[1] : self::SEND_RECEIVE;
    }

    public function __toString(): string
    {
        return implode("\r\n", [
            'v=0',
            "o={$this->username} {$this->sessionId} {$this->version} IN IP4 {$this->ip}",
            's=-',
            "c=IN IP4 {$this->ip}",
            't=0 0',
            "m=audio {$this->rtpPort} RTP/AVP 0 8 101",
            'a=rtpmap:0 PCMU/8000',
            'a=rtpmap:8 PCMA/8000',
            'a=rtpmap:101 telephone-event/8000',
            'a=fmtp:101 0-16',
            'a=ptime:20',
            "a={$this->direction}",
        ])."\r\n";
    }
}
