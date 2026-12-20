<?php

declare(strict_types=1);

namespace GouveaTech\Events\Contract;

/** Resolves a service at dispatch time so scoped containers can honor the active execution scope. */
interface ListenerResolverInterface
{
    public function resolve(string $serviceId, string $method): callable;
}
