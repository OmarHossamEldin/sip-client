<?php

namespace Reneknox\Sip\Behaviour;

use Reneknox\Sip\Call\Call;
use Reneknox\Sip\Message\Enums\Method;
use Reneknox\Sip\Subscription\Subscription;

final class NotifyBehaviour extends Behaviour
{
    public function method(): Method
    {
        return Method::NOTIFY;
    }

    public function handle(IncomingRequest $incoming): void
    {
        $usage = $incoming->usage ?? $this->agent->dialogs()->subscriptionAwaitingNotify($incoming->request);

        if ($usage instanceof Subscription) {
            $incoming->respond(200);
            $usage->receiveNotify($incoming->request);

            return;
        }

        if ($usage instanceof Call && self::eventPackage((string) $incoming->request->header('Event')) === 'refer') {
            $incoming->respond(200);
            $usage->receiveTransferProgress($incoming->request);

            return;
        }

        $this->rejectOutsideDialog($incoming);
    }

    public static function eventPackage(string $event): string
    {
        return strtolower(trim(explode(';', $event)[0]));
    }
}
