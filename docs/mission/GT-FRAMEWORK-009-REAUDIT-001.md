# GT-FRAMEWORK-009-REAUDIT-001 — Independent audit of `gouveatech/events` v0.1.0

> **Retomada:** Audit of `b9ca324` (report HEAD `940cd5e`) is complete. Three real defects and one measurable performance problem were fixed in `ac06615`, with regression tests; CI is 12/12 green on that SHA.
> **Decisions:** Recursion through a *new* Fiber cannot be bounded by this package (PHP exposes no parent Fiber); it is documented and pinned by a test, not hidden.
> **Verdict:** **APROVADO** for `v0.1.0` at `ac06615` (not at `b9ca324`). No tag, release or Packagist publication was made.

Auditor: Claudinho (independent of the author, Capivara). Evidence from the original mission was reused only where the code did not change: PSR-14 ordering, stop checks, exception propagation, freeze and the PHP 8.1–8.5 matrix.

## Defects found and fixed

| # | Defect | Evidence | Fix | Regression |
|---|---|---|---|---|
| 1 | A closure declared inside a class could not type its event as `self` or `parent`; registration threw "not compatible". | Probe on `b9ca324`. | `ListenerSignature` resolves `self`/`parent` for closures with `getClosureScopeClass()`. | `testClosureDeclaredInAClassMayTypeItsEventAsSelfOrParent`, `testClosureSelfTypeStillRejectsAnIncompatibleEventType` |
| 2 | A subscriber yielding anything other than `ListenerSubscription` produced a PHP warning and a `TypeError`, not `ListenerRegistrationException`. | Probe with a string and `null` item. | Items are read once, validated with `instanceof`, and the whole batch fails before any insert. | `testSubscriberYieldingAnythingButSubscriptionsFailsAtomicallyWithoutWarnings` |
| 3 | Removing a service listener during dispatch let the in-flight snapshot re-create its signature-cache entry (small, permanent leak per removed id). | Reflection on `serviceSignatureKeys`. | The cache is written only for ids that are still registered (`liveServiceIds`). | `testRemovingAServiceListenerDuringDispatchDoesNotRetainItsSignatureCache` |
| 4 | Every dispatch scanned **all** registered listeners with `instanceof`, including those for other events. | Reproducible: 10 / 100 / 1,000 unrelated listeners cost 3.5 / 14.0 / 127.2 µs per dispatch. | Matching descriptors are cached per concrete event class (max 256 classes), cleared on every add or remove. The cache stores no listener objects or service instances. After the fix: 1.95 / 1.89 / 1.89 µs. | `testMatchCacheIsInvalidatedByEveryRegistryChange`, `testMatchCacheIsBoundedAndNeverChangesResults`; new `unrelated` benchmark case |
| 5 | Documentation was wrong: ARCHITECTURE.md said service resolution fails before any listener runs; resolution is lazy, so earlier listeners have already run. THREAT-MODEL.md denied an event-class cache. | Probe: `['first']` ran before the failure. | Both documents corrected. | `testCoreResolutionFailureStopsLaterListenersAndNeverRunsThemOutOfOrder` pins the real behaviour |

Test run against the old `ListenerRegistry`/`ListenerSignature`: tests for defects 1, 2 and 3 fail; they pass after the fix.

## Attack surface examined, no defect

- **PSR-14:** identity of the returned event, descending priority with stable ties, stop checked before the first listener and before resolving the next service, exceptions unchanged, class/parent/interface/enum matching, leading-backslash event types, static string callables, duplicate registrations with independent ids, freeze on add/remove/resolver.
- **Depth and Fibers:** depth restored in `finally` after exceptions, per-Fiber `WeakMap` emptied when a suspended Fiber is destroyed, interleaved Fibers do not affect each other's depth.
- **Snapshot:** provider and resolver are snapshotted when `getListenersForEvent()` is called; a listener added or removed during dispatch affects only later dispatches.
- **Core integration (real Core, no runtime dependency):** two Fibers interleaving on one shared dispatcher each see only their own scoped state (`tenant-a`, `tenant-b`); a dispatch with no active scope fails with `ScopeNotActiveException` and the next scope works; a missing service stops the dispatch at that listener; a double `register` is refused; the registry is frozen after bootstrap; singleton service listeners are shared, which is the consumer's declared lifetime and is documented.
- **Cross-tenant reuse:** the registry stores only descriptors and class names, never request or tenant state. State can leak only through closures or listener objects the application registers itself; this is the documented consumer responsibility.

## Limitation proven, not fixable here

PHP offers no way to learn which Fiber started the current one. A listener that creates a new Fiber which dispatches again starts a fresh depth, so the limit does not bound recursion through new Fibers. Each Fiber has its own stack, so this is an unbounded-memory path, not a stack overflow. It requires deliberate listener code. Recorded in THREAT-MODEL.md and pinned by `testDepthLimitDoesNotFollowRecursionThroughNewFibersAsDocumentedPlatformLimit`.

Other legitimate limits, unchanged: the registry rejects listeners that do not declare exactly one parameter and listeners that need `__call` (they cannot be reflected); the package cannot inspect closure captures; there is no transaction, queue or persistence behaviour (out of scope).

## Benchmark review

`benchmarks/run.php` uses a fresh dispatcher per case, 1,000 warm-up dispatches and `hrtime`. Two observations: the `repeated` case is identical to `hundred`, so it is not an independent measurement; and the original suite had no case that grows with unrelated registrations, which hid defect 4. The `unrelated` case (1,000 listeners on another event) was added. Comparative figures, same Windows / PHP 8.5.13 machine, 10,000 iterations: one listener 2.27 µs, stoppable with 100 registered 2.56 µs (was 8.06 µs), unrelated 2.29 µs. Reflection cost is paid once per registration (and once per service callable shape), never per dispatch for direct listeners. No comparison with Symfony or Laravel was made or implied.

## Verification

| Check | Result |
|---|---|
| `composer validate --strict`, PHP lint (27 files), `composer audit --locked` | Passed |
| PHPUnit, no Core | 36 tests, 72 assertions, 5 skipped (Core integration) |
| PHPUnit, real Core autoloader | 36 tests, 88 assertions, 0 skipped (original suite: 20 / 50) |
| PHPStan level max, no baseline, no ignores | No errors (Core exceptions added to the optional stub file) |
| Examples (`basic`, `subscriber`) | Executed |
| Code Audit (`scan . --fail-on low`, `scan --changed`) and git-meta | 0 findings |
| CI run `50616737298` on `ac06615` | 12 / 12 jobs green: PHP 8.1–8.5 × Ubuntu and Windows, Core integration, Code Audit and Git metadata |

Locally only PHP 8.5.13 was available; 8.1–8.4 are proven by CI only. 16 tests were added (14 adversarial plus the two match-cache tests).

## Commits

- `ac06615bc03b3e8bb82eed7f3d97be25630d2e11` — fixes, tests, benchmark case and documentation (CI-verified).
- This report is a documentation-only commit on top.

## Verdict

**APROVADO** for release `v0.1.0` at `ac06615` or a later documentation-only commit. `b9ca324` is not approved as delivered. The tag and Packagist publication remain the owner's decision.
