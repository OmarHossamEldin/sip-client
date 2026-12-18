<?php

namespace Reneknox\Sip;

enum SubscriptionStatus: string
{
    case Subscribing = 'subscribing';
    case Pending = 'pending';
    case Active = 'active';
    case Terminated = 'terminated';
}
