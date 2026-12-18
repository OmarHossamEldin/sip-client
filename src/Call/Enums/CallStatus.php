<?php

namespace Reneknox\Sip\Call\Enums;

enum CallStatus: string
{
    case Calling = 'calling';
    case WaitingToCancel = 'waiting-to-cancel';
    case Proceeding = 'proceeding';
    case Ringing = 'ringing';
    case Cancelling = 'cancelling';
    case Offered = 'offered';
    case RingingLocally = 'ringing-locally';
    case Answered = 'answered';
    case HangingUp = 'hanging-up';
    case Ended = 'ended';

    public function isEstablished(): bool
    {
        return $this === self::Answered;
    }

    public function isOver(): bool
    {
        return $this === self::Ended;
    }
}
