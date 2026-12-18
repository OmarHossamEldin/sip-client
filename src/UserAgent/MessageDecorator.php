<?php

namespace Reneknox\Sip\UserAgent;

use Reneknox\Sip\Message\Enums\Method;
use Reneknox\Sip\Message\Request;
use Reneknox\Sip\Message\Response;

/**
 * Stamps the headers this user agent adds to everything it sends.
 */
final class MessageDecorator
{
    public function __construct(
        private readonly LocalEndpoint $endpoint,
        private readonly BehaviourRegistry $behaviours,
    ) {}

    public function request(Request $request): Request
    {
        $request = $request
            ->withoutHeader('Via')
            ->withHeader('Max-Forwards', $request->header('Max-Forwards') ?? '70');

        $request = new Request(
            $request->method,
            $request->uri,
            $request->headers->withPrepended('Via', (string) $this->endpoint->newVia()),
            $request->body,
        );

        if (! $request->hasHeader('User-Agent')) {
            $request = $request->withHeader('User-Agent', UserAgent::NAME);
        }

        if ($request->is(Method::INVITE) && ! $request->hasHeader('Allow')) {
            $request = $request->withHeader('Allow', $this->behaviours->allowedMethods());
        }

        return $request;
    }

    /** The same request sent again as a new transaction: a fresh branch and the next CSeq. */
    public function nextAttempt(Request $request): Request
    {
        $cseq = $request->cseq();

        return $request
            ->withTopVia($this->endpoint->newVia())
            ->withHeader('CSeq', ($cseq->number + 1)." {$cseq->method}");
    }

    public function response(Response $response): Response
    {
        $response = $response->withHeader('Server', UserAgent::NAME);
        $method = $response->cseq()->method;

        if ($response->status > 100 && $response->status < 300 && in_array($method, ['INVITE', 'SUBSCRIBE', 'UPDATE', 'REFER'], true) && ! $response->hasHeader('Contact')) {
            $response = $response->withHeader('Contact', (string) $this->endpoint->contact());
        }

        if (($response->isSuccess() && in_array($method, ['INVITE', 'OPTIONS'], true)) || $response->status === 405) {
            $response = $response->withHeader('Allow', $this->behaviours->allowedMethods());
        }

        return $response;
    }
}
