<?php

namespace Reneknox\Sip;

enum RegistrationStatus: string
{
    case Unregistered = 'unregistered';
    case Registering = 'registering';
    case Registered = 'registered';
    case Failed = 'failed';
}
