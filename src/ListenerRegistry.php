<?php

declare(strict_types=1);

namespace GouveaTech\Events;

use GouveaTech\Events\Contract\EventSubscriberInterface;
use GouveaTech\Events\Contract\ListenerResolverInterface;
use GouveaTech\Events\Exception\ListenerRegistrationException;
use GouveaTech\Events\Exception\ListenerResolutionException;
use GouveaTech\Events\Registry\ListenerEntry;
use GouveaTech\Events\Registry\ListenerSignature;
use Psr\EventDispatcher\ListenerProviderInterface;

/** An instance-scoped, explicit PSR-14 listener registry. */
final class ListenerRegistry implements ListenerProviderInterface
{
    private const MATCH_CACHE_LIMIT = 256;

    /** @var list<ListenerEntry> */
    private array $entries = [];
    /** @var array<int, string> registration ID => validated callable signature key */
    private array $serviceSignatureKeys = [];
    /** @var array<int, true> IDs of registrations that are still registered and reference a service */
    private array $liveServiceIds = [];
    /** @var array<class-string, list<ListenerEntry>> matching entries per concrete event class; cleared on every change */
    private array $matchCache = [];
    private int $nextId = 1;
    private bool $frozen = false;

    public function __construct(private ?ListenerResolverInterface $resolver = null)
    {
    }

    /** Register a callable. Equal priorities retain the order in which registrations were made. */
    public function addListener(string $eventType, callable $listener, int $priority = 0): int
    {
        $this->assertMutable();
        self::assertEventType($eventType);
        ListenerSignature::assertCompatible($eventType, $listener);

        return $this->insert($eventType, $priority, $listener, null, null, self::callableLabel($listener));
    }

    /** Register a service method that is resolved on each dispatch in the active execution scope. */
    public function addServiceListener(string $eventType, string $serviceId, string $method, int $priority = 0): int
    {
        $this->assertMutable();
        self::assertEventType($eventType);
        self::assertServiceReference($serviceId, $method);

        return $this->insert($eventType, $priority, null, $serviceId, $method, $serviceId . '::' . $method);
    }

    /**
     * Register all entries from a subscriber atomically.
     *
     * @return list<int> registration IDs in subscriber declaration order
     */
    public function addSubscriber(EventSubscriberInterface $subscriber): array
    {
        $this->assertMutable();
        /** @var list<array{ListenerSubscription, string}> $prepared */
        $prepared = [];
        foreach (self::declarationsOf($subscriber) as $subscription) {
            if (!$subscription instanceof ListenerSubscription) {
                throw new ListenerRegistrationException('A subscriber must yield only ListenerSubscription objects.');
            }
            self::assertEventType($subscription->eventType);
            if ($subscription->isServiceReference()) {
                self::assertServiceReference((string) $subscription->serviceId, (string) $subscription->method);
                $prepared[] = [$subscription, (string) $subscription->serviceId . '::' . (string) $subscription->method];
                continue;
            }

            if (!is_callable($subscription->listener)) {
                throw new ListenerRegistrationException('A subscriber contains a non-callable listener.');
            }
            ListenerSignature::assertCompatible($subscription->eventType, $subscription->listener);
            $prepared[] = [$subscription, self::callableLabel($subscription->listener)];
        }

        $ids = [];
        foreach ($prepared as [$subscription, $target]) {
            $ids[] = $this->insert(
                $subscription->eventType,
                $subscription->priority,
                $subscription->listener,
                $subscription->serviceId,
                $subscription->method,
                $target,
            );
        }

        return $ids;
    }

    /** Remove one registration. Duplicate declarations remain independent registrations. */
    public function removeListener(int $registrationId): bool
    {
        $this->assertMutable();
        foreach ($this->entries as $index => $entry) {
            if ($entry->id === $registrationId) {
                array_splice($this->entries, $index, 1);
                $this->matchCache = [];
                unset($this->serviceSignatureKeys[$registrationId], $this->liveServiceIds[$registrationId]);

                return true;
            }
        }

        return false;
    }

    /** Prevent any later registration, resolver replacement, or removal. Safe to call repeatedly. */
    public function freeze(): void
    {
        $this->frozen = true;
    }

    public function isFrozen(): bool
    {
        return $this->frozen;
    }

    public function setResolver(ListenerResolverInterface $resolver): void
    {
        $this->assertMutable();
        $this->resolver = $resolver;
    }

    public function hasServiceListeners(): bool
    {
        $entries = $this->entries;
        foreach ($entries as $entry) {
            if ($entry->isServiceReference()) {
                return true;
            }
        }

        return false;
    }

    public function hasResolver(): bool
    {
        return $this->resolver !== null;
    }

    /** @return list<ListenerInfo> */
    public function describe(?string $eventType = null): array
    {
        if ($eventType !== null) {
            self::assertEventType($eventType);
        }

        $descriptions = [];
        $entries = $this->entries;
        foreach ($entries as $entry) {
            if ($eventType !== null && $entry->eventType !== $eventType) {
                continue;
            }
            $descriptions[] = new ListenerInfo(
                $entry->id,
                $entry->eventType,
                $entry->priority,
                $entry->isServiceReference() ? 'service' : 'callable',
                $entry->target,
            );
        }

        return $descriptions;
    }

    /** @return iterable<callable> */
    public function getListenersForEvent(object $event): iterable
    {
        $class = $event::class;
        $matching = $this->matchCache[$class] ?? null;
        if ($matching === null) {
            $matching = [];
            foreach ($this->entries as $entry) {
                $eventType = $entry->eventType;
                if ($event instanceof $eventType) {
                    $matching[] = $entry;
                }
            }
            if (count($this->matchCache) >= self::MATCH_CACHE_LIMIT) {
                $this->matchCache = [];
            }
            $this->matchCache[$class] = $matching;
        }

        return $this->resolveSnapshot($matching, $event, $this->resolver);
    }

    /**
     * @param list<ListenerEntry> $matching
     * @return iterable<callable>
     */
    private function resolveSnapshot(array $matching, object $event, ?ListenerResolverInterface $resolver): iterable
    {
        foreach ($matching as $entry) {
            if ($event instanceof \Psr\EventDispatcher\StoppableEventInterface && $event->isPropagationStopped()) {
                return;
            }
            if (!$entry->isServiceReference()) {
                if (!is_callable($entry->listener)) {
                    throw new ListenerResolutionException('A registered callable is no longer callable.');
                }
                yield $entry->listener;
                continue;
            }

            if ($resolver === null) {
                throw new ListenerResolutionException(
                    "No listener resolver is configured for service '{$entry->serviceId}'.",
                );
            }

            $listener = $resolver->resolve((string) $entry->serviceId, (string) $entry->method);
            $signatureKey = ListenerSignature::cacheKey($listener);
            if ($signatureKey === null || ($this->serviceSignatureKeys[$entry->id] ?? null) !== $signatureKey) {
                try {
                    ListenerSignature::assertCompatible($entry->eventType, $listener);
                } catch (ListenerRegistrationException $failure) {
                    throw new ListenerResolutionException(
                        "Resolved listener '{$entry->serviceId}::{$entry->method}' is incompatible with '{$entry->eventType}'.",
                        previous: $failure,
                    );
                }
                if ($signatureKey !== null && isset($this->liveServiceIds[$entry->id])) {
                    $this->serviceSignatureKeys[$entry->id] = $signatureKey;
                }
            }
            yield $listener;
        }
    }

    /**
     * Untrusted-shape read of a subscriber: its items are validated before use.
     *
     * @return list<mixed>
     */
    private static function declarationsOf(EventSubscriberInterface $subscriber): array
    {
        $items = [];
        foreach ($subscriber->subscriptions() as $item) {
            $items[] = $item;
        }

        return $items;
    }

    private function insert(
        string $eventType,
        int $priority,
        mixed $listener,
        ?string $serviceId,
        ?string $method,
        string $target,
    ): int {
        $id = $this->nextId++;
        $entry = new ListenerEntry($id, $eventType, $priority, $id, $listener, $serviceId, $method, $target);
        $position = count($this->entries);
        foreach ($this->entries as $index => $existing) {
            if ($priority > $existing->priority) {
                $position = $index;
                break;
            }
        }
        array_splice($this->entries, $position, 0, [$entry]);
        $this->matchCache = [];
        if ($serviceId !== null) {
            $this->liveServiceIds[$id] = true;
        }

        return $id;
    }

    private function assertMutable(): void
    {
        if ($this->frozen) {
            throw new ListenerRegistrationException('The listener registry is frozen.');
        }
    }

    private static function assertEventType(string $eventType): void
    {
        if ($eventType === '' || (!class_exists($eventType) && !interface_exists($eventType) && !enum_exists($eventType))) {
            throw new ListenerRegistrationException("Event type '{$eventType}' must be an existing class, interface, or enum.");
        }
    }

    private static function assertServiceReference(string $serviceId, string $method): void
    {
        if (trim($serviceId) === '' || !preg_match('/^[A-Za-z_][A-Za-z0-9_]*$/D', $method)) {
            throw new ListenerRegistrationException('A service listener requires a non-empty ID and a public method name.');
        }
    }

    private static function callableLabel(callable $listener): string
    {
        if (is_array($listener)) {
            $target = is_object($listener[0]) ? $listener[0]::class : (string) $listener[0];

            return $target . '::' . (string) $listener[1];
        }
        if ($listener instanceof \Closure) {
            return '{closure}';
        }
        if (is_string($listener)) {
            return $listener;
        }

        if (is_object($listener)) {
            return $listener::class . '::__invoke';
        }

        return '{callable}';
    }
}
