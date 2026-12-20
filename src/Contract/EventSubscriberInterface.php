<?php

declare(strict_types=1);

namespace GouveaTech\Events\Contract;

use GouveaTech\Events\ListenerSubscription;

/** An explicitly registered object that returns its listener declarations. */
interface EventSubscriberInterface
{
    /** @return iterable<ListenerSubscription> */
    public function subscriptions(): iterable;
}
