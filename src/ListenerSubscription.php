<?php

declare(strict_types=1);

namespace GouveaTech\Events;

/** A declarative listener entry returned by an EventSubscriberInterface implementation. */
final class ListenerSubscription
{
    private function __construct(
        public readonly string $eventType,
        public readonly int $priority,
        public readonly mixed $listener,
        public readonly ?string $serviceId,
        public readonly ?string $method,
    ) {
    }

    public static function forCallable(string $eventType, callable $listener, int $priority = 0): self
    {
        return new self($eventType, $priority, $listener, null, null);
    }

    public static function forService(string $eventType, string $serviceId, string $method, int $priority = 0): self
    {
        return new self($eventType, $priority, null, $serviceId, $method);
    }

    public function isServiceReference(): bool
    {
        return $this->serviceId !== null;
    }
}
