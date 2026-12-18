<?php

namespace Reneknox\Sip\Dialog;

use Reneknox\Sip\Message\Enums\Method;
use Reneknox\Sip\Message\Headers;
use Reneknox\Sip\Message\NameAddress;
use Reneknox\Sip\Message\Request;
use Reneknox\Sip\Message\Response;
use Reneknox\Sip\Message\Uri;

final class Dialog
{
    /** @param list<string> $routeSet */
    private function __construct(
        public readonly string $callId,
        public readonly string $localTag,
        private string $remoteTag,
        public readonly NameAddress $localParty,
        public readonly NameAddress $remoteParty,
        private int $localSequence,
        private ?int $remoteSequence,
        private Uri $remoteTarget,
        private array $routeSet,
        private bool $confirmed,
    ) {}

    public static function asCaller(Request $request, Response $response): self
    {
        $contact = $response->contact();

        return new self(
            callId: $request->callId(),
            localTag: (string) $request->from()->tag(),
            remoteTag: (string) $response->toTag(),
            localParty: $request->from()->withoutParameters(),
            remoteParty: $request->to()->withoutParameters(),
            localSequence: $request->cseq()->number,
            remoteSequence: null,
            remoteTarget: $contact === null ? $request->uri : $contact->uri,
            routeSet: array_reverse($response->recordRoutes()),
            confirmed: $response->isSuccess(),
        );
    }

    public static function asCallee(Request $request, string $localTag, ?int $localSequence = null): self
    {
        $contact = $request->contact();

        return new self(
            callId: $request->callId(),
            localTag: $localTag,
            remoteTag: (string) $request->from()->tag(),
            localParty: $request->to()->withoutParameters(),
            remoteParty: $request->from()->withoutParameters(),
            localSequence: $localSequence ?? random_int(1, 1000),
            remoteSequence: $request->cseq()->number,
            remoteTarget: $contact === null ? $request->from()->uri : $contact->uri,
            routeSet: $request->headerValues('Record-Route'),
            confirmed: false,
        );
    }

    public static function idFor(string $callId, string $localTag, string $remoteTag): string
    {
        return "{$callId}|{$localTag}|{$remoteTag}";
    }

    public static function idOfIncomingRequest(Request $request): string
    {
        return self::idFor($request->callId(), (string) $request->to()->tag(), (string) $request->from()->tag());
    }

    public static function idOfResponse(Response $response): string
    {
        return self::idFor($response->callId(), (string) $response->from()->tag(), (string) $response->toTag());
    }

    public function id(): string
    {
        return self::idFor($this->callId, $this->localTag, $this->remoteTag);
    }

    public function remoteTag(): string
    {
        return $this->remoteTag;
    }

    public function remoteTarget(): Uri
    {
        return $this->remoteTarget;
    }

    /** @return list<string> */
    public function routeSet(): array
    {
        return $this->routeSet;
    }

    public function localSequence(): int
    {
        return $this->localSequence;
    }

    public function isConfirmed(): bool
    {
        return $this->confirmed;
    }

    public function confirm(?Response $success = null): void
    {
        if ($success !== null && ! $this->confirmed) {
            $this->routeSet = array_reverse($success->recordRoutes());
            $this->refreshTarget($success);
        }

        $this->confirmed = true;
    }

    public function refreshTarget(Request|Response $message): void
    {
        $contact = $message->contact();
        if ($contact !== null) {
            $this->remoteTarget = $contact->uri;
        }
    }

    public function acceptsRemoteSequence(Request $request): bool
    {
        $number = $request->cseq()->number;
        if ($this->remoteSequence !== null && $number < $this->remoteSequence) {
            return false;
        }

        if ($request->method !== 'ACK' && $request->method !== 'CANCEL') {
            $this->remoteSequence = $number;
        }

        return true;
    }

    public function request(Method $method, ?int $sequence = null): Request
    {
        if ($sequence === null) {
            $sequence = $method->consumesSequenceNumber() ? ++$this->localSequence : $this->localSequence;
        }

        [$uri, $routes] = $this->requestTargetAndRoutes();

        $headers = Headers::from([
            'From' => (string) $this->localParty->withTag($this->localTag),
            'To' => (string) $this->remoteParty->withTag($this->remoteTag),
            'Call-ID' => $this->callId,
            'CSeq' => "{$sequence} {$method->value}",
        ]);

        if ($routes !== []) {
            $headers = $headers->with('Route', $routes);
        }

        return new Request($method->value, $uri, $headers);
    }

    /** @return array{Uri, list<string>} */
    private function requestTargetAndRoutes(): array
    {
        if ($this->routeSet === []) {
            return [$this->remoteTarget, []];
        }

        $firstRoute = NameAddress::parse($this->routeSet[0]);
        if ($firstRoute->uri->hasParameter('lr')) {
            return [$this->remoteTarget, $this->routeSet];
        }

        return [$firstRoute->uri, [...array_slice($this->routeSet, 1), "<{$this->remoteTarget}>"]];
    }
}
