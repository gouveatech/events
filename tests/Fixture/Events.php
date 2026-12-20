<?php

declare(strict_types=1);

namespace GouveaTech\Events\Tests\Fixture;

use GouveaTech\Events\Contract\EventSubscriberInterface;
use GouveaTech\Events\ListenerSubscription;
use GouveaTech\Events\Contract\StoppableEventInterface;
use Closure;

interface TaggedEvent
{
}

class BaseDomainEvent
{
}

final class DomainEvent extends BaseDomainEvent implements TaggedEvent
{
    public function __construct(public readonly string $name = 'domain')
    {
    }
}

final class PlainEvent
{
}

final class StoppableDomainEvent implements StoppableEventInterface
{
    private bool $stopped = false;

    public function stop(): void
    {
        $this->stopped = true;
    }

    public function isPropagationStopped(): bool
    {
        return $this->stopped;
    }
}

final class FiberEvent
{
    public function __construct(public readonly bool $suspend)
    {
    }
}

final class DeclaredSubscriber implements EventSubscriberInterface
{
    private readonly Closure $listener;

    public function __construct(callable $listener)
    {
        $this->listener = Closure::fromCallable($listener);
    }

    public function subscriptions(): iterable
    {
        yield ListenerSubscription::forCallable(DomainEvent::class, $this->listener, 5);
        yield ListenerSubscription::forCallable(DomainEvent::class, $this->listener, -1);
    }
}

final class ScopedCoreListener
{
    public function handle(CoreScopeEvent $event): void
    {
        $event->listeners[] = $this;
    }
}

final class CoreScopeEvent
{
    /** @var list<ScopedCoreListener> */
    public array $listeners = [];
}
