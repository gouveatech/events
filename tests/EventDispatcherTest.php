<?php

declare(strict_types=1);

namespace GouveaTech\Events\Tests;

use Fiber;
use GouveaTech\Events\EventDispatcher;
use GouveaTech\Events\Exception\DispatchDepthExceededException;
use GouveaTech\Events\Exception\ListenerRegistrationException;
use GouveaTech\Events\ListenerRegistry;
use GouveaTech\Events\Tests\Fixture\BaseDomainEvent;
use GouveaTech\Events\Tests\Fixture\DomainEvent;
use GouveaTech\Events\Tests\Fixture\FiberEvent;
use GouveaTech\Events\Tests\Fixture\PlainEvent;
use GouveaTech\Events\Tests\Fixture\StoppableDomainEvent;
use GouveaTech\Events\Tests\Fixture\TaggedEvent;
use PHPUnit\Framework\TestCase;
use RuntimeException;

final class EventDispatcherTest extends TestCase
{
    public function testDispatchReturnsTheSameEventObjectAndMatchesClassParentAndInterface(): void
    {
        $registry = new ListenerRegistry();
        $calls = [];
        $seen = [];
        $registry->addListener(BaseDomainEvent::class, static function (BaseDomainEvent $event) use (&$calls, &$seen): void {
            $calls[] = 'parent';
            $seen[] = $event;
        });
        $registry->addListener(TaggedEvent::class, static function (TaggedEvent $event) use (&$calls, &$seen): void {
            $calls[] = 'interface';
            $seen[] = $event;
        });
        $registry->addListener(DomainEvent::class, static function (DomainEvent $event) use (&$calls, &$seen): void {
            $calls[] = 'class';
            $seen[] = $event;
        });
        $event = new DomainEvent();

        self::assertSame($event, (new EventDispatcher($registry))->dispatch($event));
        self::assertSame(['parent', 'interface', 'class'], $calls);
        foreach ($seen as $observedEvent) {
            self::assertSame($event, $observedEvent);
        }
    }

    public function testStoppableEventIsCheckedBeforeEachListener(): void
    {
        $registry = new ListenerRegistry();
        $calls = [];
        $registry->addListener(StoppableDomainEvent::class, static function (StoppableDomainEvent $event) use (&$calls): void {
            $calls[] = 'stop';
            $event->stop();
        }, 10);
        $registry->addListener(StoppableDomainEvent::class, static function (StoppableDomainEvent $event) use (&$calls): void {
            $calls[] = 'must-not-run';
        });

        $event = new StoppableDomainEvent();
        self::assertSame($event, (new EventDispatcher($registry))->dispatch($event));
        self::assertSame(['stop'], $calls);
    }

    public function testListenerExceptionPropagatesWithoutBeingWrappedOrSwallowed(): void
    {
        $registry = new ListenerRegistry();
        $failure = new RuntimeException('listener failed');
        $registry->addListener(DomainEvent::class, static function (DomainEvent $event) use ($failure): void {
            throw $failure;
        });

        try {
            (new EventDispatcher($registry))->dispatch(new DomainEvent());
            self::fail('The listener exception was swallowed.');
        } catch (RuntimeException $caught) {
            self::assertSame($failure, $caught);
        }
    }

    public function testNestedDispatchIsSupportedAndInfiniteRecursionIsBounded(): void
    {
        $registry = new ListenerRegistry();
        $dispatcher = new EventDispatcher($registry, 3);
        $calls = 0;
        $registrationId = $registry->addListener(DomainEvent::class, static function (DomainEvent $event) use (&$calls, $dispatcher): void {
            $calls++;
            if ($calls < 3) {
                $dispatcher->dispatch(new DomainEvent());
            }
        });
        $dispatcher->dispatch(new DomainEvent());
        self::assertSame(3, $calls);

        $registry->removeListener($registrationId);
        $recursiveId = $registry->addListener(DomainEvent::class, static function (DomainEvent $event) use ($dispatcher): void {
            $dispatcher->dispatch(new DomainEvent());
        });
        try {
            $dispatcher->dispatch(new DomainEvent());
            self::fail('Recursive dispatch exceeded the configured depth without failing.');
        } catch (DispatchDepthExceededException) {
            self::assertGreaterThanOrEqual(3, $calls);
        }
        $registry->removeListener($recursiveId);
        self::assertInstanceOf(DomainEvent::class, $dispatcher->dispatch(new DomainEvent()));
    }

    public function testRecursionDepthIsIsolatedBetweenFibers(): void
    {
        $registry = new ListenerRegistry();
        $registry->addListener(FiberEvent::class, static function (FiberEvent $event): void {
            if ($event->suspend) {
                Fiber::suspend('paused');
            }
        });
        $dispatcher = new EventDispatcher($registry, 1);
        $first = new Fiber(static function () use ($dispatcher): void {
            $dispatcher->dispatch(new FiberEvent(true));
        });
        self::assertSame('paused', $first->start());

        $second = new Fiber(static function () use ($dispatcher): void {
            $dispatcher->dispatch(new FiberEvent(false));
        });
        $second->start();
        self::assertTrue($second->isTerminated());
        $first->resume();
        self::assertTrue($first->isTerminated());
    }

    public function testListenerListIsSnapshottedForTheCurrentDispatch(): void
    {
        $registry = new ListenerRegistry();
        $calls = [];
        $secondId = 0;
        $registry->addListener(PlainEvent::class, static function (PlainEvent $event) use (&$calls, $registry, &$secondId): void {
            $calls[] = 'first';
            $registry->removeListener($secondId);
        }, 10);
        $secondId = $registry->addListener(PlainEvent::class, static function (PlainEvent $event) use (&$calls): void {
            $calls[] = 'second';
        });
        $dispatcher = new EventDispatcher($registry);

        $dispatcher->dispatch(new PlainEvent());
        self::assertSame(['first', 'second'], $calls);
        $dispatcher->dispatch(new PlainEvent());
        self::assertSame(['first', 'second', 'first'], $calls);
    }

    public function testDispatchCanUseAnExternalPsrListenerProvider(): void
    {
        $provider = new class implements \Psr\EventDispatcher\ListenerProviderInterface {
            /** @return iterable<callable> */
            public function getListenersForEvent(object $event): iterable
            {
                return [static function (PlainEvent $event): void {
                }];
            }
        };
        $event = new PlainEvent();
        self::assertSame($event, (new EventDispatcher($provider))->dispatch($event));
    }
}
