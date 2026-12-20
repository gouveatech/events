# GT-FRAMEWORK-009-RELEASE-FINAL — Events v0.1.0

> **Retomada:** Packagist indexes `v0.1.0`; the public Events consumer and the combined Logging + Events + Core consumer passed.
> **Release:** annotated tag `v0.1.0` remains at `a520c1a6a1b96555e2ef7605f3cc507f5fd9ddc5`; no tag was moved or recreated.
> **Scope:** this report records Events homologation and public cross-package integration. Claudinho's separate Logging report records the standalone Logging tests.
> **Next:** none for Events public homologation; the consolidated inventory records both package results.

## Result

**APROVADO, PUBLICADO E HOMOLOGADO** for `gouveatech/events v0.1.0` and the public `Logging + Events + Core` integration.

## Approved code and release artifacts

- Approved functional SHA: `ac06615bc03b3e8bb82eed7f3d97be25630d2e11`.
- The two commits after the functional SHA and before the tag were documentation-only: independent audit report `c460165611efd5534e63fe87a18936a8282f1582` and release changelog preparation `a520c1a6a1b96555e2ef7605f3cc507f5fd9ddc5`.
- Annotated tag object: `bebe9c18fc726ce7cf9ff11d82c7561f7aad5182`; peeled target: `a520c1a6a1b96555e2ef7605f3cc507f5fd9ddc5`.
- Stable GitHub Release: <https://github.com/gouveatech/events/releases/tag/v0.1.0>.
- Packagist package: <https://packagist.org/packages/gouveatech/events>.
- Tagged manifest: MIT, PHP `>=8.1 <8.6`, PSR-4 `GouveaTech\Events\` from `src/`, and only `psr/event-dispatcher ^1.0` as a required runtime package. Core and Logging are optional/independent integrations.

## Public Packagist installation

### Events consumer

An isolated temporary consumer at `%TEMP%\gouveatech-events-v0.1.0-consumer-20261220` ran `composer require gouveatech/events:^0.1.0` with stable minimum stability, no custom repositories, no VCS/path source, and `--prefer-dist`.

- Installed `gouveatech/events v0.1.0` as a ZIP dist and `psr/event-dispatcher 1.0.0` as a stable ZIP dist.
- Packagist `source.reference` and `dist.reference` both equal `a520c1a6a1b96555e2ef7605f3cc507f5fd9ddc5`, which equals the immutable tag target.
- `composer validate --strict` passed; `composer audit --locked` reported no advisories.
- Consumer `vendor/autoload.php` loaded the Events dispatcher and PSR-14 contracts.
- Both distributed examples ran successfully. The copied `examples/basic.php` SHA-256 matched the copy from the installed vendor dist: `77501913FD4B1FA976E34F61898A54DA2419BB99E4832EE5AE72BFD46C9836DB`.

### Logging consumer

A separate clean temporary consumer at `%TEMP%\gouveatech-logging-v0.1.0-consumer-20261220` installed `gouveatech/logging:^0.1.0` from Packagist by ZIP dist, with stable minimum stability and no custom repositories.

- Installed `gouveatech/logging v0.1.0` and `psr/log 3.0.2`.
- Logging source and dist refs both equal `3fecedcaaf962095b7042e314e22dc6288011f14`, the immutable Logging tag target.
- `composer validate --strict` passed, `composer audit --locked` reported no advisories, and the vendor autoloader loaded `GouveaTech\Logging\Logger` and `Psr\Log\LoggerInterface`.
- This clean manifest includes a description. It closes the earlier temporary-consumer validation warning recorded in Claudinho's report; it did not repeat or replace his 15/15 Logging functional checks.

### Combined consumer: Logging + Events + Core

An isolated temporary consumer at `%TEMP%\gouveatech-framework-008-009-combined-20261220` required `gouveatech/core:^0.1.0`, `gouveatech/events:^0.1.0`, and `gouveatech/logging:^0.1.0`. It used stable-only constraints, no repositories, aliases, VCS source or development versions, and installed public ZIP distributions.

| Package | Installed version | Packagist source and dist ref | Published tag target |
|---|---|---|---|
| `gouveatech/core` | `v0.1.0` | `e03116a64232126ba6fedffca6709a9e9142c47c` | `e03116a64232126ba6fedffca6709a9e9142c47c` |
| `gouveatech/events` | `v0.1.0` | `a520c1a6a1b96555e2ef7605f3cc507f5fd9ddc5` | `a520c1a6a1b96555e2ef7605f3cc507f5fd9ddc5` |
| `gouveatech/logging` | `v0.1.0` | `3fecedcaaf962095b7042e314e22dc6288011f14` | `3fecedcaaf962095b7042e314e22dc6288011f14` |

Stable transitive packages were `psr/container 2.0.2`, `psr/event-dispatcher 1.0.0`, and `psr/log 3.0.2`. `composer validate --strict` passed and `composer audit --locked` reported no advisories.

## Functional evidence

### Events public dist

- PSR-14 dispatch returned the identical event object.
- Higher priorities ran first; equal priorities retained registration order; a declarative subscriber ran at its declared priority.
- A stoppable event prevented the next listener from running.
- A listener exception propagated as the same exception object.
- Separate `ListenerRegistry` instances did not share listeners.
- Both package examples ran from code copied out of the installed public dist.

### Combined public integration

The consumer booted Core with the public `LoggingServiceProvider` and `EventsServiceProvider`, then resolved a service listener inside two separate Core work-unit scopes. Each scoped listener emitted an event log through the public PSR-3 logger.

- Core resolved a different scoped listener per work unit (`tenant-a`, `tenant-b`).
- Events preserved event identity and resolved the listener from the active scope.
- Logging recorded the matching tenant and correlation ID for each dispatch, without cross-scope values.
- A client-supplied tenant field did not replace the scoped tenant in log `extra`.
- A synthetic API-token sentinel was redacted before reaching the in-memory handler.
- The installed versions and source/dist references above came only from Packagist. Neither Events nor Logging declares the other as a runtime dependency.

Claudinho's dedicated Logging report, `logging/docs/mission/GT-FRAMEWORK-008-RELEASE-FINAL.md`, records its full 15/15 standalone functional checks, including PSR-3 levels, redaction, handlers, tenant isolation, correlation middleware, Multitenant, and Core.

## Quality and limitations

- Independent audit approval and the prior functional evidence remain valid; no functional file changed after `ac06615`.
- Release-target CI run [50623460448](https://github.com/gouveatech/events/actions/runs/50623460448) passed 12/12 jobs. The previous documentation commit CI [50625248504](https://github.com/gouveatech/events/actions/runs/50625248504) also passed 12/12, including PHP 8.1–8.5 on Ubuntu and Windows, Core integration, Code Audit, and Git metadata.
- Initial Events and combined dist downloads used Composer 2.9.5. Composer 2.11.4 from an isolated temporary PHAR copy then verified the locked consumers with `install`, `validate --strict`, and `audit --locked`; the standalone Logging consumer was installed with 2.11.4. The global Composer installation was not changed.
- All consumer values were synthetic. No real customer data was used.
- No new functional defect was found. The documented platform limit remains: the package's nested-dispatch depth limit cannot follow recursion into a newly created Fiber.
- No tag or release was moved or recreated.
