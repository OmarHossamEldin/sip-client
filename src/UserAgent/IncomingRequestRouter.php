<?php

namespace Reneknox\Sip\UserAgent;

use Reneknox\Sip\Behaviour\IncomingRequest;
use Reneknox\Sip\Message\Enums\Method;
use Reneknox\Sip\Message\Request;
use Reneknox\Sip\Message\Response;
use Reneknox\Sip\Transaction\ServerTransaction;

/**
 * Checks each incoming request and hands it to the behaviour for its method.
 */
final class IncomingRequestRouter
{
    private const SUPPORTED_EXTENSIONS = ['100rel'];

    public function __construct(
        private readonly UserAgent $agent,
        private readonly BehaviourRegistry $behaviours,
        private readonly DialogRegistry $dialogs,
        private readonly EventHub $events,
    ) {}

    public function receiveRequest(Request $request, ?ServerTransaction $transaction): void
    {
        $this->events->defer(function () use ($request, $transaction): void {
            $usage = $this->dialogs->forIncomingRequest($request);

            if ($transaction === null) {
                $this->behaviours->ack()->receive($request, $usage);

                return;
            }

            $this->route(new IncomingRequest($request, $transaction, $this->agent, $usage));
        });
    }

    public function receiveStrayResponse(Response $response): void
    {
        if (! $response->isSuccess() || $response->cseq()->method !== 'INVITE') {
            return;
        }

        $this->dialogs->forResponse($response)?->receiveSuccessRetransmission($response);
    }

    private function route(IncomingRequest $incoming): void
    {
        $request = $incoming->request;
        $dialog = $incoming->usage?->dialog();

        if ($dialog !== null && ! $dialog->acceptsRemoteSequence($request)) {
            $incoming->respond(500);

            return;
        }

        $unsupported = array_values(array_diff(
            array_map('strtolower', $request->headerValues('Require')),
            self::SUPPORTED_EXTENSIONS,
        ));
        if ($unsupported !== [] && ! $request->is(Method::CANCEL)) {
            $incoming->respond(420, ['Unsupported' => $unsupported]);

            return;
        }

        $behaviour = $this->behaviours->forMethod($request->method);
        if ($behaviour === null) {
            $incoming->respond(501);

            return;
        }

        $behaviour->handle($incoming);
    }
}
