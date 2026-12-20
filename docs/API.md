# API Reference

## `EventDispatcher`

Implements `Psr\EventDispatcher\EventDispatcherInterface`.

```php
new EventDispatcher(ListenerProviderInterface $listenerProvider, int $maxNestedDispatchDepth = 64);
dispatch(object $event): object;
```

Dispatch is synchronous, passes the same object to each selected listener, returns that exact object, checks `Psr\EventDispatcher\StoppableEventInterface` before every callback, and lets listener exceptions propagate. The depth limit is 1 to 4096 and is tracked separately for each Fiber and the main execution.

## `ListenerRegistry`

Implements `Psr\EventDispatcher\ListenerProviderInterface`.

```php
addListener(string $eventType, callable $listener, int $priority = 0): int;
addServiceListener(string $eventType, string $serviceId, string $method, int $priority = 0): int;
addSubscriber(EventSubscriberInterface $subscriber): list<int>;
removeListener(int $registrationId): bool;
freeze(): void;
isFrozen(): bool;
describe(?string $eventType = null): list<ListenerInfo>;
setResolver(ListenerResolverInterface $resolver): void;
```

`eventType` must name an existing class, interface, or enum. A callable must accept exactly one compatible event argument and cannot require a by-reference or variadic event parameter. Larger priorities run first; registration order breaks ties. Duplicate registrations are independent. `removeListener()` removes only the supplied registration ID.

`describe()` returns registration IDs, event types, priorities, listener kind, and a safe target label. It never returns callable instances or closure captures. Passing an event type filters exact registrations for that type.

`freeze()` is idempotent. After freezing, add, remove, and resolver replacement throw `ListenerRegistrationException`.

## Subscribers

Implement `GouveaTech\Events\Contract\EventSubscriberInterface::subscriptions()` and return `ListenerSubscription::forCallable(...)` or `ListenerSubscription::forService(...)`. All declarations are validated before any are added, so an invalid declaration does not partially register a subscriber.

## Service resolution

Implement `ListenerResolverInterface::resolve(string $serviceId, string $method): callable`. The resolver is called as dispatch reaches each service listener in its snapshotted order. It must return a callable compatible with the declared event type or throw. The optional Core adapter resolves the service from the active Core container scope.

## Stoppable events

Consumers may implement `GouveaTech\Events\Contract\StoppableEventInterface` or the PSR interface directly. The dispatcher checks `isPropagationStopped()` immediately before each listener.

## Instrumentation

Wrap a PSR dispatcher in `InstrumentedEventDispatcher` and provide `DispatchInstrumentationInterface`. The callback receives the same event and elapsed nanoseconds only after a successful dispatch. Listener failures remain unchanged and do not produce a success callback. An instrumentation callback exception propagates after listener execution.
