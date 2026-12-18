<?php

namespace Reneknox\Sip\Behaviour;

use Reneknox\Sip\Dialog\DialogUsage;
use Reneknox\Sip\Message\Request;
use Reneknox\Sip\Message\Response;
use Reneknox\Sip\Transaction\ServerTransaction;
use Reneknox\Sip\UserAgent\UserAgent;

final class IncomingRequest
{
    public function __construct(
        public readonly Request $request,
        public readonly ServerTransaction $transaction,
        public readonly UserAgent $agent,
        public readonly ?DialogUsage $usage = null,
    ) {}

    /** @param array<string, string|list<string>> $headers */
    public function respond(int $status, array $headers = [], string $body = '', ?string $contentType = null, ?string $toTag = null): Response
    {
        $response = Response::for($this->request, $status, $toTag ?? $this->agent->endpoint()->newTag());
        foreach ($headers as $name => $value) {
            $response = is_array($value) ? $response->withHeaderValues($name, $value) : $response->withHeader($name, $value);
        }

        if ($body !== '') {
            $response = $response->withBody($body, $contentType);
        }

        $response = $this->agent->decorateResponse($response);
        $this->transaction->respond($response);

        return $response;
    }
}
