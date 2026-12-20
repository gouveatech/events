<?php

declare(strict_types=1);

namespace GouveaTech\Events\Core;

use GouveaTech\Core\Application\Application;
use GouveaTech\Core\Config\ConfigRepository;
use GouveaTech\Core\Container\Container;
use GouveaTech\Core\Provider\ServiceProvider;
use GouveaTech\Events\EventDispatcher;
use GouveaTech\Events\ListenerRegistry;
use LogicException;
use Psr\EventDispatcher\EventDispatcherInterface;
use Psr\EventDispatcher\ListenerProviderInterface;

/** Explicit, optional bridge to Core; Core is not a runtime dependency of the package. */
final class EventsServiceProvider implements ServiceProvider
{
    private ?ListenerRegistry $registry;

    public function __construct(?ListenerRegistry $registry = null, private readonly int $maxNestedDispatchDepth = 64)
    {
        $this->registry = $registry;
    }

    public function id(): string
    {
        return 'gouveatech.events';
    }

    /** @return list<string> */
    public function dependencies(): array
    {
        return [];
    }

    public function register(Container $container, ConfigRepository $configuration): void
    {
        $registry = $this->registry ?? new ListenerRegistry();
        foreach ([EventDispatcherInterface::class, ListenerProviderInterface::class, ListenerRegistry::class] as $id) {
            if ($container->has($id)) {
                throw new LogicException("Core service '{$id}' is already registered.");
            }
        }

        if ($registry->hasServiceListeners() && !$registry->hasResolver()) {
            $registry->setResolver(new ContainerListenerResolver($container));
        }
        $dispatcher = new EventDispatcher($registry, $this->maxNestedDispatchDepth);
        $registry->freeze();
        $container->instance(ListenerRegistry::class, $registry);
        $container->instance(ListenerProviderInterface::class, $registry);
        $container->instance(EventDispatcherInterface::class, $dispatcher);
    }

    public function boot(Application $application): void
    {
    }

    public function shutdown(Application $application): void
    {
    }
}
