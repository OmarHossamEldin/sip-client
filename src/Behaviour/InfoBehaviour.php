<?php

namespace Reneknox\Sip\Behaviour;

use InvalidArgumentException;
use Reneknox\Sip\Call\Call;
use Reneknox\Sip\Dialog\Dialog;
use Reneknox\Sip\Message\Enums\Method;
use Reneknox\Sip\Message\Request;

final class InfoBehaviour extends Behaviour
{
    public const DTMF_CONTENT_TYPE = 'application/dtmf-relay';

    public function method(): Method
    {
        return Method::INFO;
    }

    public function dtmf(Dialog $dialog, string $digit, int $durationMilliseconds = 160): Request
    {
        if (! preg_match('/^[0-9*#A-D]$/i', $digit)) {
            throw new InvalidArgumentException("Invalid DTMF digit: {$digit}");
        }

        return $dialog->request(Method::INFO)->withBody(
            'Signal='.strtoupper($digit)."\r\nDuration={$durationMilliseconds}\r\n",
            self::DTMF_CONTENT_TYPE,
        );
    }

    public static function digitIn(Request $info): ?string
    {
        if ($info->contentType() !== self::DTMF_CONTENT_TYPE) {
            return null;
        }

        return preg_match('/^Signal\s*=\s*([0-9*#A-D])\s*$/mi', $info->body, $matches) ? strtoupper($matches[1]) : null;
    }

    public function handle(IncomingRequest $incoming): void
    {
        if (! $incoming->usage instanceof Call) {
            $this->rejectOutsideDialog($incoming);

            return;
        }

        $incoming->respond(200);
        $incoming->usage->receiveInfo($incoming->request);
    }
}
