<?php

namespace Reneknox\Sip\Registration\Enums;

enum RegistrationStatus: string
{
    case Unregistered = 'unregistered';
    case Registering = 'registering';
    case Registered = 'registered';
    case Failed = 'failed';
}
