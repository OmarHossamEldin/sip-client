<?php

namespace Reneknox\Sip\Subscription\Enums;

enum SubscriptionStatus: string
{
    case Subscribing = 'subscribing';
    case Pending = 'pending';
    case Active = 'active';
    case Terminated = 'terminated';
}
