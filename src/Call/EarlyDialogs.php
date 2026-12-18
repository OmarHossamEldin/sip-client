<?php

namespace Reneknox\Sip\Call;

use Reneknox\Sip\Dialog\Dialog;
use Reneknox\Sip\Message\Request;
use Reneknox\Sip\Message\Response;

/**
 * The early dialogs a forked INVITE creates, one per remote tag, and which reliable provisionals each has had acknowledged.
 */
final class EarlyDialogs
{
    /** @var array<string, Dialog> */
    private array $dialogs = [];

    /** @var array<string, int> */
    private array $acknowledgedSequences = [];

    public function reset(): void
    {
        $this->dialogs = [];
    }

    public function track(Request $invite, Response $provisional): Dialog
    {
        return $this->dialogs[(string) $provisional->toTag()] ??= Dialog::asCaller($invite, $provisional);
    }

    /** The dialog the 2xx confirms: the early one with its tag, or a new one. */
    public function confirmedBy(Request $invite, Response $success): Dialog
    {
        return $this->dialogs[(string) $success->toTag()] ?? Dialog::asCaller($invite, $success);
    }

    /** Whether this reliable provisional is new and needs a PRACK; repeats and older RSeqs do not. */
    public function needsAcknowledgement(Response $reliableProvisional): bool
    {
        $sequence = (int) trim((string) $reliableProvisional->header('RSeq'));
        $tag = (string) $reliableProvisional->toTag();
        if ($sequence <= ($this->acknowledgedSequences[$tag] ?? 0)) {
            return false;
        }

        $this->acknowledgedSequences[$tag] = $sequence;

        return true;
    }
}
