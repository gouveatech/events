<?php

declare(strict_types=1);

namespace GouveaTech\Events\Tests;

use GouveaTech\Core\Config\ConfigRepository;
use GouveaTech\Core\Container\Container;
use GouveaTech\Core\Container\Lifetime;
use GouveaTech\Core\Lifecycle\WorkUnitType;
use GouveaTech\Events\Core\EventsServiceProvider;
use GouveaTech\Events\ListenerRegistry;
use GouveaTech\Events\Tests\Fixture\CoreScopeEvent;
use GouveaTech\Events\Tests\Fixture\ScopedCoreListener;
use LogicException;
use PHPUnit\Framework\TestCase;
use Psr\EventDispatcher\EventDispatcherInterface;

final class CoreServiceProviderTest extends TestCase
{
    public function testCoreProviderResolvesScopedServicesInTheirActiveExecutionScope(): void
    {
        if (!interface_exists('GouveaTech\\Core\\Provider\\ServiceProvider')) {
            self::markTestSkipped('Optional gouveatech/core is not installed in this consumer.');
        }

        $container = new Container();
        $container->bind(ScopedCoreListener::class, lifetime: Lifetime::SCOPED);

        $registry = new ListenerRegistry();
        $registry->addServiceListener(CoreScopeEvent::class, ScopedCoreListener::class, 'handle');
        $provider = new EventsServiceProvider($registry);
        $provider->register($container, new ConfigRepository([]));
        $dispatcher = $container->get(EventDispatcherInterface::class);
        if (!$dispatcher instanceof EventDispatcherInterface) {
            throw new LogicException('Core did not resolve the registered PSR dispatcher.');
        }

        $first = new CoreScopeEvent();
        $second = new CoreScopeEvent();
        $container->runInScope(WorkUnitType::TEST, static function () use ($dispatcher, $first, $second): void {
            $dispatcher->dispatch($first);
            $dispatcher->dispatch($second);
        });

        $third = new CoreScopeEvent();
        $container->runInScope(WorkUnitType::TEST, static function () use ($dispatcher, $third): void {
            $dispatcher->dispatch($third);
        });

        self::assertSame($first->listeners[0], $second->listeners[0]);
        self::assertNotSame($second->listeners[0], $third->listeners[0]);
    }
}
