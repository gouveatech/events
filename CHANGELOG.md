# Changelog

This project follows Keep a Changelog conventions. The published `v0.1.0` release remains under its original MIT terms.

## [0.2.2] - 2026-12-28

- `LICENSE` now names this release among the versions it applies to. The license terms are unchanged.
- PHP code, APIs and behavior are unchanged.

## [0.2.1] - 2026-12-28

- Fix the distributed examples so they find Composer's consumer autoloader when Events is installed as a dependency.
- Add a regression test that runs both examples in an installed-package layout.
- Keep the source-available license terms introduced in `v0.2.0`; no public runtime API or dependency changed.

## [0.2.0] - 2026-12-27

- Apply the approved GouveaTech source-available license terms. The published `v0.1.0` release remains under MIT.
- No PHP API or runtime requirements changed.

## [0.1.0] - 2026-12-20

### Added

- Initial synchronous PSR-14 dispatcher implementing `EventDispatcherInterface`, `ListenerProviderInterface`, and stoppable event semantics.
- Explicit listener registration, stable priority ordering, class/interface/parent/enum matching, subscribers, controlled removal, freeze, and safe introspection.
- Optional Core service-provider and container listener-resolution adapters; Core is not a runtime dependency.
- Bounded Fiber-local nested dispatch, instrumentation decorator, adversarial tests, executable examples, and reproducible benchmarks.

### Fixed

- Closures declared inside a class can type their event parameter as `self` or `parent` (they were rejected).
- A subscriber yielding anything other than `ListenerSubscription` objects now fails atomically with `ListenerRegistrationException` instead of a PHP warning and `TypeError`.
- Removing a service listener during dispatch no longer leaves a stale entry in the signature cache.
- Listener matching is cached per concrete event class and invalidated on every change: with 1,000 listeners registered for other events, dispatch fell from about 127 µs to about 1.9 µs in a local sample.
- Corrected ARCHITECTURE.md: service listeners are resolved lazily, not before the first listener runs.
