<?php

declare(strict_types=1);

namespace GouveaTech\Events;

use GouveaTech\Events\Contract\DispatchInstrumentationInterface;
use Psr\EventDispatcher\EventDispatcherInterface;

/** Adds a success timing callback without intercepting listener exceptions. */
final class InstrumentedEventDispatcher implements EventDispatcherInterface
{
    public function __construct(
        private readonly EventDispatcherInterface $inner,
        private readonly DispatchInstrumentationInterface $instrumentation,
    ) {
    }

    public function dispatch(object $event): object
    {
        $startedAt = hrtime(true);
        $result = $this->inner->dispatch($event);
        $this->instrumentation->dispatchCompleted($event, hrtime(true) - $startedAt);

        return $result;
    }
}
