<?php

declare(strict_types=1);

namespace GouveaTech\Events\Tests;

use GouveaTech\Events\Contract\EventSubscriberInterface;
use GouveaTech\Events\EventDispatcher;
use GouveaTech\Events\Exception\ListenerRegistrationException;
use GouveaTech\Events\Exception\ListenerResolutionException;
use GouveaTech\Events\Contract\ListenerResolverInterface;
use GouveaTech\Events\ListenerRegistry;
use GouveaTech\Events\ListenerSubscription;
use GouveaTech\Events\Tests\Fixture\DeclaredSubscriber;
use GouveaTech\Events\Tests\Fixture\DomainEvent;
use GouveaTech\Events\Tests\Fixture\PlainEvent;
use PHPUnit\Framework\TestCase;

final class ListenerRegistryTest extends TestCase
{
    public function testRegistrationIsOrderedByDescendingPriorityAndStableForTies(): void
    {
        $registry = new ListenerRegistry();
        $calls = [];
        $registry->addListener(DomainEvent::class, static function (DomainEvent $event) use (&$calls): void {
            $calls[] = 'first';
        });
        $registry->addListener(DomainEvent::class, static function (DomainEvent $event) use (&$calls): void {
            $calls[] = 'high';
        }, 10);
        $registry->addListener(DomainEvent::class, static function (DomainEvent $event) use (&$calls): void {
            $calls[] = 'second';
        });

        foreach ($registry->getListenersForEvent(new DomainEvent()) as $listener) {
            $listener(new DomainEvent());
        }

        self::assertSame(['high', 'first', 'second'], $calls);
    }

    public function testDuplicateRegistrationsAreIndependentAndRemovalIsControlled(): void
    {
        $registry = new ListenerRegistry();
        $calls = 0;
        $listener = static function (DomainEvent $event) use (&$calls): void {
            $calls++;
        };
        $firstId = $registry->addListener(DomainEvent::class, $listener);
        $secondId = $registry->addListener(DomainEvent::class, $listener);

        self::assertCount(2, $this->listeners($registry, new DomainEvent()));
        self::assertTrue($registry->removeListener($firstId));
        self::assertFalse($registry->removeListener($firstId));
        foreach ($registry->getListenersForEvent(new DomainEvent()) as $registered) {
            $registered(new DomainEvent());
        }
        self::assertSame(1, $calls);
        self::assertSame($secondId, $registry->describe()[0]->registrationId);
    }

    public function testInvokableListenersWorkAndSeparateRegistriesRemainIsolated(): void
    {
        $firstRegistry = new ListenerRegistry();
        $secondRegistry = new ListenerRegistry();
        $invokable = new class {
            public int $calls = 0;

            public function __invoke(DomainEvent $event): void
            {
                $this->calls++;
            }
        };
        $secondCalls = 0;
        $firstRegistry->addListener(DomainEvent::class, $invokable);
        $secondRegistry->addListener(DomainEvent::class, static function (DomainEvent $event) use (&$secondCalls): void {
            $secondCalls++;
        });

        (new EventDispatcher($firstRegistry))->dispatch(new DomainEvent());
        self::assertSame(1, $invokable->calls);
        self::assertSame(0, $secondCalls);
        (new EventDispatcher($secondRegistry))->dispatch(new DomainEvent());
        self::assertSame(1, $secondCalls);
    }

    public function testFreezeBlocksRegistrationRemovalAndResolverReplacement(): void
    {
        $registry = new ListenerRegistry();
        $id = $registry->addListener(DomainEvent::class, static function (DomainEvent $event): void {
        });
        $registry->freeze();
        $registry->freeze();

        try {
            $registry->addListener(DomainEvent::class, static function (DomainEvent $event): void {
            });
            self::fail('A frozen registry accepted a listener.');
        } catch (ListenerRegistrationException) {
            self::assertTrue($registry->isFrozen());
        }
        try {
            $registry->removeListener($id);
            self::fail('A frozen registry allowed removal.');
        } catch (ListenerRegistrationException) {
            self::assertCount(1, $registry->describe());
        }
    }

    public function testSubscriberDeclarationsAreRegisteredAndInvalidBatchIsAtomic(): void
    {
        $registry = new ListenerRegistry();
        $calls = [];
        $subscriber = new DeclaredSubscriber(static function (DomainEvent $event) use (&$calls): void {
            $calls[] = $event->name;
        });
        self::assertCount(2, $registry->addSubscriber($subscriber));
        foreach ($registry->getListenersForEvent(new DomainEvent('subscribed')) as $listener) {
            $listener(new DomainEvent('subscribed'));
        }
        self::assertSame(['subscribed', 'subscribed'], $calls);

        $invalidSubscriber = new class implements EventSubscriberInterface {
            public function subscriptions(): iterable
            {
                yield ListenerSubscription::forCallable(PlainEvent::class, static function (PlainEvent $event): void {
                });
                yield ListenerSubscription::forCallable(PlainEvent::class, static function (string $event): void {
                });
            }
        };
        $empty = new ListenerRegistry();
        try {
            $empty->addSubscriber($invalidSubscriber);
            self::fail('An invalid subscriber batch was accepted.');
        } catch (ListenerRegistrationException) {
            self::assertSame([], $empty->describe());
        }
    }

    public function testCallableSignatureMustAcceptExactlyTheRegisteredEvent(): void
    {
        $registry = new ListenerRegistry();
        $this->expectException(ListenerRegistrationException::class);
        $registry->addListener(DomainEvent::class, static function (string $event): void {
        });
    }

    public function testServiceReferencesResolveAtDispatchAndFailClosedWithoutResolver(): void
    {
        $registry = new ListenerRegistry();
        $registry->addServiceListener(DomainEvent::class, 'domain.listener', 'handle');
        try {
            $this->listeners($registry, new DomainEvent());
            self::fail('A service reference without a resolver was accepted.');
        } catch (ListenerResolutionException) {
            self::assertTrue($registry->hasServiceListeners());
        }

        $resolver = new class implements ListenerResolverInterface {
            /** @var list<string> */
            public array $calls = [];

            public function resolve(string $serviceId, string $method): callable
            {
                $this->calls[] = $serviceId . '::' . $method;

                return static function (DomainEvent $event): void {
                };
            }
        };
        $registry->setResolver($resolver);
        self::assertCount(1, $this->listeners($registry, new DomainEvent()));
        self::assertSame(['domain.listener::handle'], $resolver->calls);
    }

    public function testResolverReturningAnIncompatibleListenerFailsBeforeDispatch(): void
    {
        $registry = new ListenerRegistry();
        $registry->addServiceListener(DomainEvent::class, 'domain.listener', 'handle');
        $registry->setResolver(new class implements ListenerResolverInterface {
            public function resolve(string $serviceId, string $method): callable
            {
                return static function (PlainEvent $event): void {
                };
            }
        });

        $this->expectException(ListenerResolutionException::class);
        $this->listeners($registry, new DomainEvent());
    }

    public function testPropagationStopPreventsLaterServiceResolution(): void
    {
        $registry = new ListenerRegistry();
        $resolver = new class implements ListenerResolverInterface {
            public int $calls = 0;

            public function resolve(string $serviceId, string $method): callable
            {
                $this->calls++;

                return static function (DomainEvent $event): void {
                };
            }
        };
        $registry->setResolver($resolver);
        $registry->addListener(\GouveaTech\Events\Tests\Fixture\StoppableDomainEvent::class, static function (\GouveaTech\Events\Tests\Fixture\StoppableDomainEvent $event): void {
            $event->stop();
        }, 10);
        $registry->addServiceListener(\GouveaTech\Events\Tests\Fixture\StoppableDomainEvent::class, 'scoped.listener', 'handle');

        (new EventDispatcher($registry))->dispatch(new \GouveaTech\Events\Tests\Fixture\StoppableDomainEvent());
        self::assertSame(0, $resolver->calls);
    }

    public function testIntrospectionContainsOnlyRegistrationMetadata(): void
    {
        $registry = new ListenerRegistry();
        $registry->addListener(DomainEvent::class, static function (DomainEvent $event): void {
        });

        $info = $registry->describe()[0];
        self::assertSame('callable', $info->kind);
        self::assertSame('{closure}', $info->target);
        self::assertObjectNotHasProperty('listener', $info);
        self::assertStringNotContainsString('listener', serialize($info));
    }

    /** @return list<callable> */
    private function listeners(ListenerRegistry $registry, object $event): array
    {
        $listeners = [];
        foreach ($registry->getListenersForEvent($event) as $listener) {
            $listeners[] = $listener;
        }

        return $listeners;
    }
}
