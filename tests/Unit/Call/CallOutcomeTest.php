<?php

use Reneknox\Sip\Call\Enums\CallOutcome;
use Reneknox\Sip\Call\Enums\CallStatus;
use Reneknox\Sip\Message\Response;

it('turns a failure response into a human outcome', function (int $status, CallOutcome $outcome) {
    expect(CallOutcome::fromFailure(Response::for(outgoing('INVITE'), $status, 't')))->toBe($outcome);
})->with([
    [486, CallOutcome::Busy], [600, CallOutcome::Busy], [603, CallOutcome::Declined],
    [404, CallOutcome::NotFound], [604, CallOutcome::NotFound], [480, CallOutcome::Unavailable],
    [503, CallOutcome::Unavailable], [408, CallOutcome::NoAnswer], [487, CallOutcome::Cancelled],
    [403, CallOutcome::Rejected], [302, CallOutcome::Failed],
]);

it('only counts a completed call as answered', function () {
    expect(CallOutcome::Completed->wasAnswered())->toBeTrue()
        ->and(CallOutcome::Busy->wasAnswered())->toBeFalse();
});

it('knows which statuses mean the call is up or over', function () {
    expect(CallStatus::Answered->isEstablished())->toBeTrue()
        ->and(CallStatus::Ringing->isEstablished())->toBeFalse()
        ->and(CallStatus::Ended->isOver())->toBeTrue();
});
