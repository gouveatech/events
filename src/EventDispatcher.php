<?php

declare(strict_types=1);

namespace GouveaTech\Events;

use Fiber;
use GouveaTech\Events\Exception\DispatchDepthExceededException;
use Psr\EventDispatcher\EventDispatcherInterface;
use Psr\EventDispatcher\ListenerProviderInterface;
use Psr\EventDispatcher\StoppableEventInterface;
use WeakMap;

/** Synchronous PSR-14 dispatcher with bounded, Fiber-local nested dispatch depth. */
final class EventDispatcher implements EventDispatcherInterface
{
    /** @var WeakMap<Fiber<mixed, mixed, mixed, mixed>, int> */
    private WeakMap $fiberDepths;
    private int $mainDepth = 0;

    public function __construct(
        private readonly ListenerProviderInterface $listenerProvider,
        private readonly int $maxNestedDispatchDepth = 64,
    ) {
        if ($maxNestedDispatchDepth < 1 || $maxNestedDispatchDepth > 4096) {
            throw new \InvalidArgumentException('Nested dispatch depth must be between 1 and 4096.');
        }
        $this->fiberDepths = new WeakMap();
    }

    public function dispatch(object $event): object
    {
        $fiber = Fiber::getCurrent();
        $depth = $fiber === null ? $this->mainDepth : ($this->fiberDepths[$fiber] ?? 0);
        if ($depth >= $this->maxNestedDispatchDepth) {
            throw new DispatchDepthExceededException(
                "Nested event dispatch exceeded the configured depth of {$this->maxNestedDispatchDepth}.",
            );
        }

        $this->setDepth($fiber, $depth + 1);
        try {
            foreach ($this->listenerProvider->getListenersForEvent($event) as $listener) {
                if ($event instanceof StoppableEventInterface && $event->isPropagationStopped()) {
                    break;
                }
                if (!is_callable($listener)) {
                    throw new \UnexpectedValueException('A PSR listener provider returned a non-callable value.');
                }
                $listener($event);
            }
        } finally {
            $this->setDepth($fiber, $depth);
        }

        return $event;
    }

    /** @param Fiber<mixed, mixed, mixed, mixed>|null $fiber */
    private function setDepth(?Fiber $fiber, int $depth): void
    {
        if ($fiber === null) {
            $this->mainDepth = $depth;

            return;
        }

        if ($depth === 0) {
            unset($this->fiberDepths[$fiber]);

            return;
        }

        $this->fiberDepths[$fiber] = $depth;
    }
}
