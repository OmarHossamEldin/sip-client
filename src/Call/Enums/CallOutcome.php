<?php

namespace Reneknox\Sip\Call\Enums;

use Reneknox\Sip\Message\Response;

enum CallOutcome: string
{
    case Completed = 'completed';
    case Busy = 'busy';
    case NoAnswer = 'no-answer';
    case Declined = 'declined';
    case NotFound = 'not-found';
    case Unavailable = 'unavailable';
    case Cancelled = 'cancelled';
    case Rejected = 'rejected';
    case Failed = 'failed';
    case Unreachable = 'unreachable';

    public static function fromFailure(Response $response): self
    {
        return match ($response->status) {
            486, 600 => self::Busy,
            603 => self::Declined,
            404, 410, 484, 604 => self::NotFound,
            480, 503 => self::Unavailable,
            408 => self::NoAnswer,
            487 => self::Cancelled,
            default => $response->status >= 400 ? self::Rejected : self::Failed,
        };
    }

    public function wasAnswered(): bool
    {
        return $this === self::Completed;
    }
}
