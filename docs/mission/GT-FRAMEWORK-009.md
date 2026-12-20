# GT-FRAMEWORK-009 — Events v0.1.0 candidate

> **Retomada:** The synchronous PSR-14 package, optional Core provider, examples, tests, benchmarks, and documentation are implemented and pushed.
> **Decisions:** Registries are instance-scoped; priorities are stable; Core service listeners resolve within the active scope; dispatch remains synchronous.
> **Proof:** Commit `b9ca32476e08d446e9acc47f992757abc084952a`; CI run `50570590266` passed all 12 jobs.
> **Next:** Record final report publication and its documentation-only CI result; release governance reservations.

## Scope and architecture

`gouveatech/events` is an independent PHP library requiring PHP `>=8.1 <8.6` and `psr/event-dispatcher:^1.0`. Core and Logging are not runtime dependencies. There is no static registry, automatic class scan, tenant context cache, queue, worker, event persistence, outbox, or post-commit mechanism.

The `EventDispatcher` implements the PSR-14 dispatcher contract. `ListenerRegistry` implements the PSR listener provider and owns explicit listener definitions. Listeners are ordered by descending integer priority and stable registration order. Duplicate registrations are independent and return separate removal IDs. Registry entries and subscriptions use readonly properties; `freeze()` prevents bootstrap registrations from changing later.

Direct callbacks are validated at registration. Service references resolve as dispatch reaches their snapshotted position, and the listener signature is checked before first use for each resolved callable shape. Class, parent, interface, and enum registrations match through `instanceof`. Registration-time ordering avoids per-dispatch sorting; callback signatures are reflected once for direct listeners and cached per stable service callable shape.

The provider snapshots matching descriptors and its resolver before listener calls. It yields in deterministic order and checks a stoppable event before resolving the next listener. A registry mutation during a callback affects later and nested dispatches; the current dispatch continues with its snapshot. Listener exceptions propagate unchanged. Nested dispatch is bounded to 64 levels by default, configurable from 1 through 4096, and tracked per Fiber with a weak map.

`GouveaTech\Events\Core\EventsServiceProvider` is an explicit optional Core adapter. It registers the PSR dispatcher and provider, freezes the supplied registry, and resolves service listener objects from Core's active container scope. The base package remains usable without Core.

## Security and scope boundaries

Events are trusted objects supplied by application code. Consumers must authenticate, validate, and authorize external input before dispatching domain events. The library does not verify tenant membership or authorization and cannot inspect state captured inside closures or listener objects. Long-lived dispatchers should use service references for scoped dependencies and keep request, tenant, credentials, and transaction data out of retained callables.

Transactions, durable delivery, queues, retries, event persistence, and after-commit delivery remain outside this mission. Consumers needing committed-state delivery must dispatch after their transaction commits or add a separately designed durable adapter.

## Baseline references

- [PSR-14](https://www.php-fig.org/psr/psr-14/) defines synchronous invocation in provider order, the original event object return, and propagation-stop checks.
- [Symfony EventDispatcher](https://symfony.com/doc/current/components/event_dispatcher.html) documents explicit listeners and subscribers, stable registration order for tied priorities, immutable dispatchers, and inspection patterns.
- [Laravel Events](https://laravel.com/docs/events) documents listener/subscriber groupings and explicit registration. This package does not adopt Laravel's discovery or queue behavior.

## Local verification

Verified on Windows with PHP 8.5.13 and Composer 2.9.5:

| Check | Result |
|---|---|
| `composer validate --strict` | Passed |
| PHP lint | Passed, 26 PHP files |
| PHPUnit without Core | Passed, 20 tests and 48 assertions; the optional Core integration test was skipped |
| PHPUnit with local Core autoloader | Passed, 20 tests and 50 assertions; no skips |
| PHPStan maximum, no baseline | Passed, no errors |
| `composer audit --locked` | Passed, no advisories |
| Basic and subscriber examples | Both executed successfully |
| Optional Core scoped listener integration | Passed: same scoped listener within one execution scope, distinct listener in another |
| GouveaTech Code Audit | Passed: 45 changed files scanned, zero findings |

### Reproducible benchmark sample

Command: `composer benchmark -- 10000`. This is a single Windows/PHP 8.5.13 sample, not a comparison with other frameworks.

| Case | Listener calls | Nanoseconds per dispatch |
|---|---:|---:|
| No listeners | 0 | 1,167.0 |
| One listener | 10,000 | 2,379.5 |
| Ten listeners | 100,000 | 7,242.5 |
| One hundred listeners | 1,000,000 | 51,734.6 |
| Class resolution | 10,000 | 2,284.0 |
| Interface resolution | 10,000 | 2,391.9 |
| Priority ordering | 1,000,000 | 51,798.5 |
| Stoppable event | 10,000 | 8,058.4 |
| Repeated dispatch | 1,000,000 | 52,063.8 |

Registering 100 listeners increased measured PHP memory usage by 60,376 bytes in this run. Machine, PHP build, event/listener body, and allocator affect these results.

## CI and Git publication

The workflow matrix covers Ubuntu and Windows with PHP 8.1, 8.2, 8.3, 8.4, and 8.5. A separate Ubuntu job checks the explicit Core provider against Core commit `1f446b3b9553cd14bd47c80d00962fc7eaf964e9`. A Code Audit job scans repository content and checks pushed commit metadata.

The initial candidate was pushed to `main` as `b9ca32476e08d446e9acc47f992757abc084952a` ([commit](https://github.com/gouveatech/events/commit/b9ca32476e08d446e9acc47f992757abc084952a)). GitHub Actions run `50570590266` ([CI run](https://github.com/gouveatech/events/actions/runs/50570590266)) completed successfully: all ten PHP 8.1–8.5 Ubuntu/Windows matrix jobs, the optional Core integration job, and the GouveaTech Code Audit and Git metadata job passed. No tag or stable release was created.
