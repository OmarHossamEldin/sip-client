<?php

namespace Reneknox\Sip\UserAgent;

use InvalidArgumentException;
use Reneknox\Sip\Behaviour\AckBehaviour;
use Reneknox\Sip\Behaviour\Behaviour;
use Reneknox\Sip\Behaviour\ByeBehaviour;
use Reneknox\Sip\Behaviour\CancelBehaviour;
use Reneknox\Sip\Behaviour\InfoBehaviour;
use Reneknox\Sip\Behaviour\InviteBehaviour;
use Reneknox\Sip\Behaviour\MessageBehaviour;
use Reneknox\Sip\Behaviour\NotifyBehaviour;
use Reneknox\Sip\Behaviour\OptionsBehaviour;
use Reneknox\Sip\Behaviour\PrackBehaviour;
use Reneknox\Sip\Behaviour\PublishBehaviour;
use Reneknox\Sip\Behaviour\ReferBehaviour;
use Reneknox\Sip\Behaviour\RegisterBehaviour;
use Reneknox\Sip\Behaviour\SubscribeBehaviour;
use Reneknox\Sip\Behaviour\UpdateBehaviour;

/**
 * The behaviour for each SIP method, and which methods this user agent accepts.
 */
final class BehaviourRegistry
{
    private const BEHAVIOURS = [
        InviteBehaviour::class, CancelBehaviour::class, ByeBehaviour::class, RegisterBehaviour::class,
        OptionsBehaviour::class, MessageBehaviour::class, InfoBehaviour::class, ReferBehaviour::class,
        SubscribeBehaviour::class, NotifyBehaviour::class, PublishBehaviour::class, UpdateBehaviour::class,
        PrackBehaviour::class,
    ];

    /** @var array<string, Behaviour> */
    private array $byMethod = [];

    private readonly AckBehaviour $ack;

    public function __construct(UserAgent $agent)
    {
        foreach (self::BEHAVIOURS as $class) {
            $behaviour = new $class($agent);
            $this->byMethod[$behaviour->method()->value] = $behaviour;
        }

        $this->ack = new AckBehaviour;
    }

    /**
     * @template T of Behaviour
     *
     * @param  class-string<T>  $class
     * @return T
     */
    public function get(string $class): Behaviour
    {
        foreach ($this->byMethod as $behaviour) {
            if ($behaviour instanceof $class) {
                return $behaviour;
            }
        }

        throw new InvalidArgumentException("Unknown behaviour {$class}");
    }

    public function forMethod(string $method): ?Behaviour
    {
        return $this->byMethod[$method] ?? null;
    }

    public function ack(): AckBehaviour
    {
        return $this->ack;
    }

    public function allowedMethods(): string
    {
        $methods = ['ACK'];
        foreach ($this->byMethod as $name => $behaviour) {
            if ($behaviour->acceptsIncoming()) {
                $methods[] = $name;
            }
        }

        return implode(', ', $methods);
    }
}
