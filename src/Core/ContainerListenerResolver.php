<?php

declare(strict_types=1);

namespace GouveaTech\Events\Core;

use GouveaTech\Core\Container\Container;
use GouveaTech\Events\Contract\ListenerResolverInterface;
use GouveaTech\Events\Exception\ListenerResolutionException;

/** Optional Core adapter. It resolves a service on each dispatch in the active execution scope. */
final class ContainerListenerResolver implements ListenerResolverInterface
{
    public function __construct(private readonly Container $container)
    {
    }

    public function resolve(string $serviceId, string $method): callable
    {
        $service = $this->container->get($serviceId);
        if (!is_object($service) || !is_callable([$service, $method])) {
            throw new ListenerResolutionException(
                "Core service '{$serviceId}' does not expose callable listener method '{$method}'.",
            );
        }

        return [$service, $method];
    }
}
