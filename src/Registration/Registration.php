<?php

namespace Reneknox\Sip\Registration;

use Reneknox\Sip\Behaviour\RegisterBehaviour;
use Reneknox\Sip\Message\Exchange;
use Reneknox\Sip\Message\NameAddress;
use Reneknox\Sip\Message\Response;
use Reneknox\Sip\Registration\Enums\RegistrationStatus;
use Reneknox\Sip\Scheduling\RefreshTimer;
use Reneknox\Sip\UserAgent\UserAgent;

final class Registration
{
    private const REFRESH_MARGIN_SECONDS = 60;

    private RegistrationStatus $status = RegistrationStatus::Unregistered;

    private readonly string $callId;

    private int $sequence = 0;

    private int $requestedExpires = 3600;

    private ?int $grantedExpires = null;

    private ?Response $lastResponse = null;

    private readonly RefreshTimer $refreshTimer;

    public function __construct(private readonly UserAgent $agent)
    {
        $this->callId = $agent->endpoint()->newCallId();
        $this->refreshTimer = new RefreshTimer($this->refreshInBackground(...));
    }

    public function status(): RegistrationStatus
    {
        return $this->status;
    }

    public function isRegistered(): bool
    {
        return $this->status === RegistrationStatus::Registered;
    }

    public function expires(): ?int
    {
        return $this->grantedExpires;
    }

    public function lastResponse(): ?Response
    {
        return $this->lastResponse;
    }

    public function register(int $expires = 3600): bool
    {
        $this->requestedExpires = $expires;
        $this->status = RegistrationStatus::Registering;

        $exchange = $this->exchange($this->agent->localContact(), $expires);
        if ($exchange->response->status === 423) {
            $minimum = (int) $exchange->response->header('Min-Expires');
            if ($minimum > $expires) {
                $this->requestedExpires = $minimum;
                $exchange = $this->exchange($this->agent->localContact(), $minimum);
            }
        }

        if (! $exchange->succeeded()) {
            $this->status = RegistrationStatus::Failed;
            $this->stopRefreshing();

            return false;
        }

        $this->grantedExpires = $this->grantedExpiresIn($exchange->response);
        $this->status = $this->grantedExpires > 0 ? RegistrationStatus::Registered : RegistrationStatus::Unregistered;
        $this->scheduleRefresh();

        return true;
    }

    public function refresh(): bool
    {
        return $this->register($this->requestedExpires);
    }

    public function unregister(): bool
    {
        $this->stopRefreshing();
        $succeeded = $this->exchange($this->agent->localContact(), 0)->succeeded();
        $this->status = RegistrationStatus::Unregistered;
        $this->grantedExpires = null;

        return $succeeded;
    }

    public function unregisterAll(): bool
    {
        $this->stopRefreshing();
        $succeeded = $this->exchange(RegisterBehaviour::ALL_BINDINGS, 0)->succeeded();
        $this->status = RegistrationStatus::Unregistered;
        $this->grantedExpires = null;

        return $succeeded;
    }

    /** @return list<NameAddress> */
    public function bindings(): array
    {
        $exchange = $this->exchange(null, null);

        return $exchange->succeeded() ? $exchange->response->contacts() : [];
    }

    public function stopRefreshing(): void
    {
        $this->refreshTimer->cancel();
    }

    private function exchange(NameAddress|string|null $contact, ?int $expires): Exchange
    {
        $request = $this->agent->behaviour(RegisterBehaviour::class)->request($this->callId, ++$this->sequence, $contact, $expires);
        $exchange = $this->agent->send($request);
        $this->sequence = $exchange->request->cseq()->number;
        $this->lastResponse = $exchange->response;

        return $exchange;
    }

    private function grantedExpiresIn(Response $response): int
    {
        $ours = $this->agent->localContact()->uri;
        foreach ($response->contacts() as $contact) {
            if ($contact->uri->user === $ours->user && $contact->uri->host === $ours->host && ($contact->uri->port ?? 5060) === ($ours->port ?? 5060)) {
                $expires = $contact->parameter('expires');
                if ($expires !== null) {
                    return (int) $expires;
                }
            }
        }

        $header = $response->header('Expires');

        return $header === null ? $this->requestedExpires : (int) $header;
    }

    private function scheduleRefresh(): void
    {
        if ($this->grantedExpires === null || $this->grantedExpires <= 0) {
            $this->stopRefreshing();

            return;
        }

        $refreshIn = $this->grantedExpires > 2 * self::REFRESH_MARGIN_SECONDS
            ? $this->grantedExpires - self::REFRESH_MARGIN_SECONDS
            : $this->grantedExpires / 2;

        $this->refreshTimer->scheduleIn($refreshIn);
    }

    private function refreshInBackground(): void
    {
        $this->agent->events()->defer(fn () => $this->refresh());
    }
}
