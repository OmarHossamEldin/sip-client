<?php

namespace Reneknox\Sip\Message\Enums;

enum Method: string
{
    case INVITE = 'INVITE';
    case ACK = 'ACK';
    case BYE = 'BYE';
    case CANCEL = 'CANCEL';
    case REGISTER = 'REGISTER';
    case OPTIONS = 'OPTIONS';
    case PRACK = 'PRACK';
    case SUBSCRIBE = 'SUBSCRIBE';
    case NOTIFY = 'NOTIFY';
    case PUBLISH = 'PUBLISH';
    case INFO = 'INFO';
    case REFER = 'REFER';
    case MESSAGE = 'MESSAGE';
    case UPDATE = 'UPDATE';

    public function carriesContact(): bool
    {
        return in_array($this, [self::INVITE, self::REGISTER, self::SUBSCRIBE, self::REFER, self::UPDATE, self::NOTIFY], true);
    }

    public function consumesSequenceNumber(): bool
    {
        return $this !== self::ACK && $this !== self::CANCEL;
    }

    /** @return list<string> */
    public static function names(): array
    {
        return array_map(fn (self $method) => $method->value, self::cases());
    }
}
