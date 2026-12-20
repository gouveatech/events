# Changelog

This project follows Keep a Changelog conventions. It has not published a stable release.

## [Unreleased]

### Fixed

- Closures declared inside a class can type their event parameter as `self` or `parent` (they were rejected).
- A subscriber yielding anything other than `ListenerSubscription` objects now fails atomically with `ListenerRegistrationException` instead of a PHP warning and `TypeError`.
- Removing a service listener during dispatch no longer leaves a stale entry in the signature cache.
- Listener matching is cached per concrete event class and invalidated on every change: with 1,000 listeners registered for other events, dispatch fell from about 127 µs to about 1.9 µs in a local sample.
- Corrected ARCHITECTURE.md: service listeners are resolved lazily, not before the first listener runs.

### Added

- Initial synchronous PSR-14 dispatcher, explicit listener registry, subscribers, priorities, removal, freeze, introspection, and optional Core provider.
- Bounded Fiber-local nested dispatch, service resolution at dispatch time, instrumentation decorator, adversarial tests, executable examples, and reproducible benchmarks.
