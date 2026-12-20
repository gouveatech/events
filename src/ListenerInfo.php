<?php

declare(strict_types=1);

namespace GouveaTech\Events;

/** Metadata only; it deliberately contains no callable object or captured values. */
final class ListenerInfo
{
    public function __construct(
        public readonly int $registrationId,
        public readonly string $eventType,
        public readonly int $priority,
        public readonly string $kind,
        public readonly string $target,
    ) {
    }
}
