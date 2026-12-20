<?php

declare(strict_types=1);

namespace GouveaTech\Events\Tests;

use Fiber;
use GouveaTech\Core\Config\ConfigRepository;
use GouveaTech\Core\Container\Container;
use GouveaTech\Core\Container\Lifetime;
use GouveaTech\Core\Lifecycle\WorkUnitType;
use GouveaTech\Events\Contract\EventSubscriberInterface;
use GouveaTech\Events\Core\EventsServiceProvider;
use GouveaTech\Events\EventDispatcher;
use GouveaTech\Events\Exception\DispatchDepthExceededException;
use GouveaTech\Events\Exception\ListenerRegistrationException;
use GouveaTech\Events\ListenerRegistry;
use PHPUnit\Framework\TestCase;
use Psr\EventDispatcher\EventDispatcherInterface;
use ReflectionProperty;
use RuntimeException;
use WeakMap;

class AuditEvent
{
    /** @var list<string> */
    public array $seen = [];
}

class AuditChildEvent extends AuditEvent
{
}

enum AuditEnumEvent
{
    case First;
}

final class AuditStopped implements \Psr\EventDispatcher\StoppableEventInterface
{
    public function isPropagationStopped(): bool
    {
        return true;
    }
}

final class AuditTenantState
{
    public string $tenant = '';
}

final class AuditScopedListener
{
    public function __construct(private readonly AuditTenantState $state)
    {
    }

    public function handle(AuditEvent $event): void
    {
        $event->seen[] = $this->state->tenant;
    }
}

class AuditBase
{
    public static function registerSelfTyped(ListenerRegistry $registry): void
    {
        $registry->addListener(static::class, static function (self $event): void {
        });
    }
}

final class AuditChild extends AuditBase
{
    public static function registerParentTyped(ListenerRegistry $registry): void
    {
        $registry->addListener(self::class, static function (parent $event): void {
        });
    }
}

/** Independent audit regressions (GT-FRAMEWORK-009-REAUDIT-001). */
final class AdversarialAuditTest extends TestCase
{
    public function testClosureDeclaredInAClassMayTypeItsEventAsSelfOrParent(): void
    {
        $registry = new ListenerRegistry();
        AuditBase::registerSelfTyped($registry);
        AuditChild::registerParentTyped($registry);

        self::assertCount(2, $registry->describe());
    }

    public function testClosureSelfTypeStillRejectsAnIncompatibleEventType(): void
    {
        $this->expectException(ListenerRegistrationException::class);
        $registry = new ListenerRegistry();
        $registry->addListener(AuditEvent::class, static function (self $event): void {
        });
    }

    public function testSubscriberYieldingAnythingButSubscriptionsFailsAtomicallyWithoutWarnings(): void
    {
        $valid = \GouveaTech\Events\ListenerSubscription::forCallable(AuditEvent::class, static function (AuditEvent $e): void {
        });
        foreach (['text', null, 12, new \stdClass()] as $item) {
            $registry = new ListenerRegistry();
            try {
                $subscriber = $this->createStub(EventSubscriberInterface::class);
                $subscriber->method('subscriptions')->willReturn([$valid, $item]);
                $registry->addSubscriber($subscriber);
                self::fail('The invalid subscriber was accepted.');
            } catch (ListenerRegistrationException) {
                self::assertSame([], $registry->describe(), 'No partial registration may remain.');
            }
        }
    }

    public function testRemovingAServiceListenerDuringDispatchDoesNotRetainItsSignatureCache(): void
    {
        $resolver = new class implements \GouveaTech\Events\Contract\ListenerResolverInterface {
            public function resolve(string $serviceId, string $method): callable
            {
                return (new AuditScopedListener(new AuditTenantState()))->handle(...);
            }
        };
        $registry = new ListenerRegistry($resolver);
        $dispatcher = new EventDispatcher($registry);
        $removeId = 0;
        $registry->addListener(AuditEvent::class, static function (AuditEvent $event) use ($registry, &$removeId): void {
            $registry->removeListener($removeId);
        }, 10);
        $removeId = $registry->addServiceListener(AuditEvent::class, AuditScopedListener::class, 'handle');

        $dispatcher->dispatch(new AuditEvent());

        $cache = (new ReflectionProperty(ListenerRegistry::class, 'serviceSignatureKeys'))->getValue($registry);
        self::assertSame([], $cache);
    }

    public function testSuspendedFiberDestroyedInsideNestedDispatchReleasesItsDepthState(): void
    {
        $registry = new ListenerRegistry();
        $dispatcher = new EventDispatcher($registry, 4);
        $registry->addListener(AuditEvent::class, static function (AuditEvent $event) use ($dispatcher): void {
            if ($event->seen === []) {
                $nested = new AuditEvent();
                $nested->seen[] = 'nested';
                $dispatcher->dispatch($nested);

                return;
            }
            Fiber::suspend();
        });
        $fiber = new Fiber(static fn () => $dispatcher->dispatch(new AuditEvent()));
        $fiber->start();
        self::assertTrue($fiber->isSuspended());
        $depths = (new ReflectionProperty(EventDispatcher::class, 'fiberDepths'))->getValue($dispatcher);
        self::assertInstanceOf(WeakMap::class, $depths);
        self::assertCount(1, $depths);
        unset($fiber);
        gc_collect_cycles();

        self::assertCount(0, $depths);
    }

    public function testDepthLimitCountsSameFiberRecursionAndRecoversAfterEveryFailure(): void
    {
        $registry = new ListenerRegistry();
        $dispatcher = new EventDispatcher($registry, 3);
        $registry->addListener(AuditEvent::class, static function (AuditEvent $event) use ($dispatcher): void {
            $dispatcher->dispatch(new AuditEvent());
        });

        for ($attempt = 0; $attempt < 3; ++$attempt) {
            try {
                $dispatcher->dispatch(new AuditEvent());
                self::fail('Recursion was not bounded.');
            } catch (DispatchDepthExceededException) {
                self::assertSame(0, (new ReflectionProperty(EventDispatcher::class, 'mainDepth'))->getValue($dispatcher));
            }
        }
    }

    public function testDepthLimitDoesNotFollowRecursionThroughNewFibersAsDocumentedPlatformLimit(): void
    {
        // PHP exposes no parent-Fiber relationship, so a listener that starts a fresh Fiber starts a fresh
        // depth. This test pins the documented limit (see THREAT-MODEL.md) with a bounded recursion.
        $registry = new ListenerRegistry();
        $dispatcher = new EventDispatcher($registry, 1);
        $calls = 0;
        $registry->addListener(AuditEvent::class, static function (AuditEvent $event) use ($dispatcher, &$calls): void {
            ++$calls;
            if ($calls < 4) {
                $fiber = new Fiber(static fn () => $dispatcher->dispatch(new AuditEvent()));
                $fiber->start();
            }
        });

        $dispatcher->dispatch(new AuditEvent());

        self::assertSame(4, $calls);
    }

    public function testMatchCacheIsInvalidatedByEveryRegistryChange(): void
    {
        $registry = new ListenerRegistry();
        $dispatcher = new EventDispatcher($registry);
        $log = [];
        $dispatcher->dispatch(new AuditEvent());

        $first = $registry->addListener(AuditEvent::class, static function (AuditEvent $e) use (&$log): void {
            $log[] = 'first';
        });
        $dispatcher->dispatch(new AuditEvent());
        $registry->addListener(AuditEvent::class, static function (AuditEvent $e) use (&$log): void {
            $log[] = 'high';
        }, 5);
        $dispatcher->dispatch(new AuditChildEvent());
        $registry->removeListener($first);
        $dispatcher->dispatch(new AuditEvent());

        self::assertSame(['first', 'high', 'first', 'high'], $log);
    }

    public function testMatchCacheIsBoundedAndNeverChangesResults(): void
    {
        $registry = new ListenerRegistry();
        $seen = 0;
        $registry->addListener(AuditEvent::class, static function (AuditEvent $e) use (&$seen): void {
            ++$seen;
        });
        $property = new ReflectionProperty(ListenerRegistry::class, 'matchCache');
        $property->setValue($registry, array_fill_keys(array_map(static fn (int $i): string => 'Fake' . $i, range(1, 256)), []));

        (new EventDispatcher($registry))->dispatch(new AuditEvent());

        $cache = $property->getValue($registry);
        self::assertIsArray($cache);
        self::assertCount(1, $cache);
        self::assertSame(1, $seen);
    }

    public function testAlreadyStoppedEventNeverReachesOrResolvesAnyListener(): void
    {
        $resolved = 0;
        $resolver = new class ($resolved) implements \GouveaTech\Events\Contract\ListenerResolverInterface {
            public function __construct(private int &$resolved)
            {
            }

            public function resolve(string $serviceId, string $method): callable
            {
                ++$this->resolved;

                return static function (AuditStopped $event): void {
                };
            }
        };
        $registry = new ListenerRegistry($resolver);
        $called = false;
        $registry->addListener(AuditStopped::class, static function (AuditStopped $event) use (&$called): void {
            $called = true;
        });
        $registry->addServiceListener(AuditStopped::class, 'service', 'handle');

        (new EventDispatcher($registry))->dispatch(new AuditStopped());

        self::assertFalse($called);
        self::assertSame(0, $resolved);
    }

    public function testEnumCasesCanBeDispatchedAndMatchedByEnumType(): void
    {
        $registry = new ListenerRegistry();
        $seen = [];
        $registry->addListener(AuditEnumEvent::class, static function (AuditEnumEvent $event) use (&$seen): void {
            $seen[] = $event->name;
        });

        $returned = (new EventDispatcher($registry))->dispatch(AuditEnumEvent::First);

        self::assertSame(AuditEnumEvent::First, $returned);
        self::assertSame(['First'], $seen);
    }

    public function testListenerExceptionStopsLaterListenersAndLeavesTheDispatcherReusable(): void
    {
        $registry = new ListenerRegistry();
        $log = [];
        $registry->addListener(AuditEvent::class, static function (AuditEvent $event) use (&$log): void {
            $log[] = 'first';
            throw new RuntimeException('boom');
        }, 10);
        $registry->addListener(AuditEvent::class, static function (AuditEvent $event) use (&$log): void {
            $log[] = 'second';
        });
        $dispatcher = new EventDispatcher($registry, 1);

        for ($i = 0; $i < 3; ++$i) {
            try {
                $dispatcher->dispatch(new AuditEvent());
            } catch (RuntimeException) {
            }
        }

        self::assertSame(['first', 'first', 'first'], $log);
    }

    public function testCoreScopedListenersStayIsolatedWhenFibersInterleaveOnOneDispatcher(): void
    {
        $container = $this->coreContainer();
        $dispatcher = $this->coreDispatcher($container);
        $out = [];
        $make = static function (string $tenant) use ($container, $dispatcher, &$out): Fiber {
            return new Fiber(static function () use ($container, $dispatcher, $tenant, &$out): void {
                $container->runInScope(WorkUnitType::TEST, static function () use ($container, $dispatcher, $tenant, &$out): void {
                    $state = $container->get(AuditTenantState::class);
                    self::assertInstanceOf(AuditTenantState::class, $state);
                    $state->tenant = $tenant;
                    Fiber::suspend();
                    $out[$tenant] = self::seenBy($dispatcher, new AuditEvent());
                });
            });
        };
        $a = $make('tenant-a');
        $b = $make('tenant-b');
        $a->start();
        $b->start();
        $b->resume();
        $a->resume();

        self::assertSame(['tenant-b' => ['tenant-b'], 'tenant-a' => ['tenant-a']], $out);
    }

    public function testCoreDispatchWithoutAnActiveScopeFailsClosedAndTheNextScopeStillWorks(): void
    {
        $container = $this->coreContainer();
        $dispatcher = $this->coreDispatcher($container);

        try {
            $dispatcher->dispatch(new AuditEvent());
            self::fail('A scoped listener was resolved without an active scope.');
        } catch (\GouveaTech\Core\Exception\ScopeNotActiveException) {
        }

        $seen = $container->runInScope(WorkUnitType::TEST, static function () use ($container, $dispatcher): mixed {
            $state = $container->get(AuditTenantState::class);
            self::assertInstanceOf(AuditTenantState::class, $state);
            $state->tenant = 'after';

            return self::seenBy($dispatcher, new AuditEvent());
        });

        self::assertSame(['after'], $seen);
    }

    public function testCoreResolutionFailureStopsLaterListenersAndNeverRunsThemOutOfOrder(): void
    {
        $this->coreContainer();
        $container = new Container();
        $log = [];
        $registry = new ListenerRegistry();
        $registry->addListener(AuditEvent::class, static function (AuditEvent $event) use (&$log): void {
            $log[] = 'first';
        }, 10);
        $registry->addServiceListener(AuditEvent::class, 'missing.service', 'handle');
        $registry->addListener(AuditEvent::class, static function (AuditEvent $event) use (&$log): void {
            $log[] = 'last';
        }, -10);
        (new EventsServiceProvider($registry))->register($container, new ConfigRepository([]));
        $dispatcher = $container->get(EventDispatcherInterface::class);
        self::assertInstanceOf(EventDispatcherInterface::class, $dispatcher);

        try {
            $dispatcher->dispatch(new AuditEvent());
            self::fail('A missing service listener was skipped silently.');
        } catch (\GouveaTech\Core\Exception\NotFoundException) {
        }

        self::assertSame(['first'], $log);
    }

    public function testCoreRegistryIsFrozenAfterBootstrapAndCannotBeRepaired(): void
    {
        $container = $this->coreContainer();
        $registry = $container->get(ListenerRegistry::class);
        self::assertInstanceOf(ListenerRegistry::class, $registry);

        $this->expectException(ListenerRegistrationException::class);
        $registry->addListener(AuditEvent::class, static function (AuditEvent $event): void {
        });
    }

    /** @return list<string> */
    private static function seenBy(EventDispatcherInterface $dispatcher, AuditEvent $event): array
    {
        $result = $dispatcher->dispatch($event);
        self::assertInstanceOf(AuditEvent::class, $result);

        return $result->seen;
    }

    private function coreContainer(): Container
    {
        if (!interface_exists('GouveaTech\\Core\\Provider\\ServiceProvider')) {
            self::markTestSkipped('Optional gouveatech/core is not installed in this consumer.');
        }

        $container = new Container();
        $container->bind(AuditTenantState::class, lifetime: Lifetime::SCOPED);
        $container->bind(AuditScopedListener::class, lifetime: Lifetime::SCOPED);
        $registry = new ListenerRegistry();
        $registry->addServiceListener(AuditEvent::class, AuditScopedListener::class, 'handle');
        (new EventsServiceProvider($registry))->register($container, new ConfigRepository([]));

        return $container;
    }

    private function coreDispatcher(Container $container): EventDispatcherInterface
    {
        $dispatcher = $container->get(EventDispatcherInterface::class);
        self::assertInstanceOf(EventDispatcherInterface::class, $dispatcher);

        return $dispatcher;
    }
}
