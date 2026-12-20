<?php

declare(strict_types=1);

namespace GouveaTech\Events\Contract;

/** Receives a measurement after a successful synchronous dispatch. */
interface DispatchInstrumentationInterface
{
    public function dispatchCompleted(object $event, int $durationNanoseconds): void;
}
