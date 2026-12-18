<?php

namespace Reneknox\Sip\Behaviour;

use Reneknox\Sip\Message\Enums\Method;
use Reneknox\Sip\UserAgent\UserAgent;

abstract class Behaviour
{
    public function __construct(protected readonly UserAgent $agent) {}

    abstract public function method(): Method;

    public function acceptsIncoming(): bool
    {
        return true;
    }

    public function handle(IncomingRequest $incoming): void
    {
        $incoming->respond(405, ['Allow' => $this->agent->allowedMethods()]);
    }

    protected function rejectOutsideDialog(IncomingRequest $incoming): void
    {
        $incoming->respond(481);
    }
}
