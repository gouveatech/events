<?php

declare(strict_types=1);

namespace GouveaTech\Events\Registry;

/** @internal Immutable registration data kept by ListenerRegistry. */
final class ListenerEntry
{
    public function __construct(
        public readonly int $id,
        public readonly string $eventType,
        public readonly int $priority,
        public readonly int $sequence,
        public readonly mixed $listener,
        public readonly ?string $serviceId,
        public readonly ?string $method,
        public readonly string $target,
    ) {
    }

    public function isServiceReference(): bool
    {
        return $this->serviceId !== null;
    }
}
