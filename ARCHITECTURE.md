# Architecture

## Runtime graph

```text
Emitter -> PSR EventDispatcherInterface -> EventDispatcher
                                         -> ListenerProviderInterface
                                         -> ListenerRegistry -> listeners
```

`EventDispatcher` depends only on the PSR listener provider contract. `ListenerRegistry` is an instance-owned provider and implements explicit registration, service references, subscribers, ordering, removal, introspection, and freezing. The optional Core adapter binds a registry and dispatcher into a Core container through Core's `ServiceProvider` lifecycle.

## Registration and ordering

Registration validates event types and direct callable signatures once. Entries are kept in priority order as they are added; dispatch does not sort or reflect over direct listeners. Service-resolved listener signatures are checked before first use for each registration and resolved callable shape. A dispatch scans the ordered entries and selects those whose declared class, parent, interface, or enum matches the event. Equal-priority entries retain their registration order. Duplicate calls to `addListener()` create separate entries with distinct IDs.

An event gets a snapshot of matching registration descriptors before listener invocation begins. The provider yields callbacks in their stored order and resolves service references only as dispatch reaches them. A stoppable event is checked by the provider before resolving the next callback, avoiding work for listeners that will not run. Removing a listener or changing the resolver during a callback affects later and nested dispatches, while the already-created outer snapshot and resolver remain unchanged. Freezing is recommended before a dispatcher is shared across work scopes.

## Scope and Fiber isolation

The registry has no static state. Nested dispatch depth is stored on the dispatcher per Fiber using a `WeakMap`; the main execution has a separate counter. Service references resolve for each dispatch through the configured resolver. Core's container then chooses the service lifetime for its active execution scope. The library does not copy tenant or request context into listener registrations.

An application can still create a captive dependency by registering a closure or listener object that retains request-scoped state in a long-lived dispatcher. The library cannot inspect arbitrary callable captures. Use explicit service references for scoped services and do not dispatch while a transaction or scope is in an invalid lifecycle state.

## Recursion and failure behavior

Nested dispatch is allowed because listeners can legitimately publish a related domain event. A configurable depth limit prevents unbounded direct or indirect recursion. The limit is per Fiber and is restored in `finally`, including after listener exceptions. The default is 64; values from 1 through 4096 are accepted.

Listener exceptions are not caught or converted. The dispatcher does not continue after an exception. Service references are resolved lazily, when dispatch reaches their position in the snapshot. A resolution failure therefore stops the dispatch at that listener: earlier listeners have already run and later ones never run. The matching descriptors for each concrete event class are cached per registry (at most 256 classes) and the cache is cleared on every registration or removal; the cache holds no listener objects or service instances.

## Integration and deferred work

`InstrumentedEventDispatcher` is a PSR dispatcher decorator that reports elapsed nanoseconds after successful dispatch. It leaves listener exceptions untouched. Queue delivery, event persistence, transactional outbox, automatic discovery, and after-commit orchestration are outside this package. Consumers can add those layers around the PSR dispatcher when separately designed.
