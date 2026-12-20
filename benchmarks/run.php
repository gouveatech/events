<?php

declare(strict_types=1);

use GouveaTech\Events\EventDispatcher;
use GouveaTech\Events\ListenerRegistry;
use Psr\EventDispatcher\StoppableEventInterface;

require dirname(__DIR__) . '/vendor/autoload.php';

interface BenchMarker
{
}

final class BenchEvent implements BenchMarker
{
}

final class BenchOtherEvent
{
}

final class BenchStoppableEvent implements StoppableEventInterface
{
    private bool $stopped = false;

    public function stop(): void
    {
        $this->stopped = true;
    }

    public function isPropagationStopped(): bool
    {
        return $this->stopped;
    }
}

$iterations = isset($argv[1]) ? filter_var($argv[1], FILTER_VALIDATE_INT) : 20000;
if (!is_int($iterations) || $iterations < 100) {
    fwrite(STDERR, "Usage: php benchmarks/run.php [iterations>=100]\n");
    exit(2);
}

/** @return array{dispatcher: EventDispatcher, event: object, calls: Closure(): int} */
$buildCase = static function (string $name) use (&$count): array {
    $registry = new ListenerRegistry();
    $count = 0;
    if ($name === 'none') {
        return ['dispatcher' => new EventDispatcher($registry), 'event' => new BenchEvent(), 'calls' => static fn (): int => $count];
    }

    $listenerCount = match ($name) {
        'one' => 1,
        'ten' => 10,
        'hundred', 'priority', 'stoppable' => 100,
        'interface' => 1,
        'class' => 1,
        'unrelated' => 1,
        default => throw new InvalidArgumentException("Unknown case '{$name}'."),
    };
    if ($name === 'unrelated') {
        // 1,000 listeners for another event type must not slow down dispatch of this event.
        for ($index = 0; $index < 1000; $index++) {
            $registry->addListener(BenchOtherEvent::class, static function (BenchOtherEvent $event): void {
            });
        }
        $registry->addListener(BenchEvent::class, static function (BenchEvent $event) use (&$count): void {
            $count++;
        });
    } elseif ($name === 'interface') {
        $registry->addListener(BenchMarker::class, static function (BenchMarker $event) use (&$count): void {
            $count++;
        });
    } elseif ($name === 'stoppable') {
        for ($index = 0; $index < $listenerCount; $index++) {
            $registry->addListener(BenchStoppableEvent::class, static function (BenchStoppableEvent $event) use (&$count, $index): void {
                $count++;
                if ($index === 0) {
                    $event->stop();
                }
            }, $listenerCount - $index);
        }
    } else {
        for ($index = 0; $index < $listenerCount; $index++) {
            $priority = $name === 'priority' ? $index % 7 : 0;
            $registry->addListener(BenchEvent::class, static function (BenchEvent $event) use (&$count): void {
                $count++;
            }, $priority);
        }
    }

    return [
        'dispatcher' => new EventDispatcher($registry),
        'event' => $name === 'stoppable' ? new BenchStoppableEvent() : new BenchEvent(),
        'calls' => static function () use (&$count): int {
            return $count;
        },
    ];
};

$names = ['none', 'one', 'ten', 'hundred', 'class', 'interface', 'priority', 'stoppable', 'unrelated', 'repeated'];
$results = [];
foreach ($names as $name) {
    $caseName = $name === 'repeated' ? 'hundred' : $name;
    $case = $buildCase($caseName);
    $eventFactory = static fn (): object => $caseName === 'stoppable' ? new BenchStoppableEvent() : new BenchEvent();
    $warmup = min(1000, $iterations);
    for ($index = 0; $index < $warmup; $index++) {
        $case['dispatcher']->dispatch($eventFactory());
    }
    $callsBefore = ($case['calls'])();
    $startedAt = hrtime(true);
    for ($index = 0; $index < $iterations; $index++) {
        $case['dispatcher']->dispatch($eventFactory());
    }
    $elapsed = hrtime(true) - $startedAt;
    $calls = ($case['calls'])() - $callsBefore;
    $results[$name] = [
        'dispatches' => $iterations,
        'listener_calls' => $calls,
        'nanoseconds_per_dispatch' => round($elapsed / $iterations, 1),
    ];
}

unset($case, $eventFactory);
gc_collect_cycles();
$memoryBefore = memory_get_usage(false);
$memoryRegistry = new ListenerRegistry();
for ($index = 0; $index < 100; $index++) {
    $memoryRegistry->addListener(BenchEvent::class, static function (BenchEvent $event): void {
    }, $index % 5);
}
$memoryBytes = memory_get_usage(false) - $memoryBefore;

echo json_encode([
    'php' => PHP_VERSION,
    'os' => PHP_OS_FAMILY,
    'iterations_per_case' => $iterations,
    'registration_memory_delta_bytes_for_100_listeners' => $memoryBytes,
    'cases' => $results,
], JSON_PRETTY_PRINT | JSON_THROW_ON_ERROR) . PHP_EOL;
