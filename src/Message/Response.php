<?php

namespace Reneknox\Sip\Message;

final class Response extends SipMessage
{
    private const REASON_PHRASES = [
        100 => 'Trying', 180 => 'Ringing', 181 => 'Call Is Being Forwarded', 182 => 'Queued', 183 => 'Session Progress',
        200 => 'OK', 202 => 'Accepted',
        400 => 'Bad Request', 401 => 'Unauthorized', 403 => 'Forbidden', 404 => 'Not Found', 405 => 'Method Not Allowed',
        407 => 'Proxy Authentication Required', 408 => 'Request Timeout', 415 => 'Unsupported Media Type',
        420 => 'Bad Extension', 423 => 'Interval Too Brief', 480 => 'Temporarily Unavailable',
        481 => 'Call/Transaction Does Not Exist', 486 => 'Busy Here', 487 => 'Request Terminated',
        488 => 'Not Acceptable Here', 489 => 'Bad Event', 491 => 'Request Pending',
        500 => 'Server Internal Error', 501 => 'Not Implemented', 503 => 'Service Unavailable', 603 => 'Decline',
    ];

    public function __construct(
        public readonly int $status,
        public readonly string $reason,
        Headers $headers,
        string $body = '',
    ) {
        parent::__construct($headers, $body);
    }

    public static function reasonFor(int $status): string
    {
        return self::REASON_PHRASES[$status] ?? 'Unknown';
    }

    public static function for(Request $request, int $status, ?string $toTag = null, ?string $reason = null): self
    {
        $to = $request->to();
        if ($toTag !== null && $to->tag() === null && $status > 100) {
            $to = $to->withTag($toTag);
        }

        $headers = Headers::from([
            'Via' => $request->headerValues('Via'),
            'From' => $request->header('From') ?? '',
            'To' => (string) $to,
            'Call-ID' => $request->callId(),
            'CSeq' => (string) $request->cseq(),
        ]);

        if ($status === 100 && $request->hasHeader('Timestamp')) {
            $headers = $headers->with('Timestamp', (string) $request->header('Timestamp'));
        }

        return new self($status, $reason ?? self::reasonFor($status), $headers);
    }

    public function isProvisional(): bool
    {
        return $this->status < 200;
    }

    public function isFinal(): bool
    {
        return $this->status >= 200;
    }

    public function isSuccess(): bool
    {
        return $this->status >= 200 && $this->status < 300;
    }

    public function isChallenge(): bool
    {
        return $this->status === 401 || $this->status === 407;
    }

    public function isReliableProvisional(): bool
    {
        return $this->status > 100
            && $this->status < 200
            && $this->hasHeader('RSeq')
            && in_array('100rel', array_map('strtolower', $this->headerValues('Require')), true);
    }

    public function toTag(): ?string
    {
        return $this->to()->tag();
    }

    public function createsDialog(): bool
    {
        return $this->status > 100 && $this->status < 300 && $this->toTag() !== null;
    }

    /** @return list<string> */
    public function recordRoutes(): array
    {
        return $this->headerValues('Record-Route');
    }

    public function startLine(): string
    {
        return "SIP/2.0 {$this->status} {$this->reason}";
    }

    protected function withParts(Headers $headers, string $body): static
    {
        return new self($this->status, $this->reason, $headers, $body);
    }
}
