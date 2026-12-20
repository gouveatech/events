<?php

declare(strict_types=1);

namespace GouveaTech\Events\Contract;

/** Framework-facing alias that remains a PSR-14 stoppable event. */
interface StoppableEventInterface extends \Psr\EventDispatcher\StoppableEventInterface
{
}
