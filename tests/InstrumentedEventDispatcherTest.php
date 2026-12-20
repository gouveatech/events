<?php

declare(strict_types=1);

namespace GouveaTech\Events\Tests;

use GouveaTech\Events\Contract\DispatchInstrumentationInterface;
use GouveaTech\Events\EventDispatcher;
use GouveaTech\Events\InstrumentedEventDispatcher;
use GouveaTech\Events\ListenerRegistry;
use GouveaTech\Events\Tests\Fixture\DomainEvent;
use PHPUnit\Framework\TestCase;
use RuntimeException;

final class InstrumentedEventDispatcherTest extends TestCase
{
    public function testInstrumentationReceivesSuccessTimingAndSameEvent(): void
    {
        $registry = new ListenerRegistry();
        $inner = new EventDispatcher($registry);
        $instrumentation = new class implements DispatchInstrumentationInterface {
            /** @var list<array{0: object, 1: int}> */
            public array $observed = [];

            public function dispatchCompleted(object $event, int $durationNanoseconds): void
            {
                $this->observed[] = [$event, $durationNanoseconds];
            }
        };
        $dispatcher = new InstrumentedEventDispatcher($inner, $instrumentation);
        $event = new DomainEvent();

        self::assertSame($event, $dispatcher->dispatch($event));
        self::assertSame($event, $instrumentation->observed[0][0]);
        self::assertGreaterThanOrEqual(0, $instrumentation->observed[0][1]);
    }

    public function testListenerFailureIsPropagatedUnchangedAndNotReportedAsSuccess(): void
    {
        $registry = new ListenerRegistry();
        $failure = new RuntimeException('listener failure');
        $registry->addListener(DomainEvent::class, static function (DomainEvent $event) use ($failure): void {
            throw $failure;
        });
        $inner = new EventDispatcher($registry);
        $instrumentation = new class implements DispatchInstrumentationInterface {
            /** @var list<object> */
            public array $observed = [];

            public function dispatchCompleted(object $event, int $durationNanoseconds): void
            {
                $this->observed[] = $event;
            }
        };

        try {
            (new InstrumentedEventDispatcher($inner, $instrumentation))->dispatch(new DomainEvent());
            self::fail('The original listener failure was swallowed.');
        } catch (RuntimeException $caught) {
            self::assertSame($failure, $caught);
            self::assertSame([], $instrumentation->observed);
        }
    }
}
