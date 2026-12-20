# GT-FRAMEWORK-009-RELEASE-FINAL — Events v0.1.0

> **Retomada:** the approved implementation remains at `ac06615`; annotated tag and GitHub Release `v0.1.0` target the later documentation-only commit `a520c1a`.
> **Decision:** keep the existing tag fixed. The GitHub release is public, but the package is not yet indexed by Packagist.
> **Blocker:** both public Packagist metadata and the isolated `composer require` check returned HTTP 404 / package not found.
> **Next step:** the Packagist account owner must submit `https://github.com/gouveatech/events`; then rerun the public consumer and combined integration checks.

## Result

**BLOQUEADO for public Composer homologation.** The stable GitHub tag and release are published. Installation from Packagist, source/dist reference verification, and the requested public functional integration remain unproven because initial Packagist registration is pending.

## Approved code and release artifacts

- Approved functional SHA: `ac06615bc03b3e8bb82eed7f3d97be25630d2e11`.
- Commits after the functional SHA and before the release tag are documentation-only: independent audit report `c460165611efd5534e63fe87a18936a8282f1582` and changelog preparation `a520c1a6a1b96555e2ef7605f3cc507f5fd9ddc5`.
- Annotated tag: [`v0.1.0`](https://github.com/gouveatech/events/releases/tag/v0.1.0), tag object `bebe9c18fc726ce7cf9ff11d82c7561f7aad5182`, peeled target `a520c1a6a1b96555e2ef7605f3cc507f5fd9ddc5`.
- Public stable GitHub Release: <https://github.com/gouveatech/events/releases/tag/v0.1.0>.
- The release notes state the Composer install command and disclose that initial Packagist registration is pending. No release assets were uploaded; a Packagist-generated dist has not been available to verify.

## Package contract

The tagged manifest declares MIT, PHP `>=8.1 <8.6`, PSR-4 `GouveaTech\Events\` from `src/`, and the stable runtime dependency `psr/event-dispatcher ^1.0`. Core is an optional integration and neither Core nor Logging is a required dependency. The release is a synchronous PSR-14 dispatcher; queues, persistence, outbox, and transaction integration are outside its scope. The per-Fiber nesting limit cannot follow recursion into a newly created Fiber, as documented and tested in the independent audit.

The changelog now describes the GitHub release separately from the pending Packagist registration. No functional source was changed after the approved SHA.

## Verification evidence

- The independent audit report [`GT-FRAMEWORK-009-REAUDIT-001.md`](GT-FRAMEWORK-009-REAUDIT-001.md) approves `ac06615` and records the full local suite and prior CI evidence.
- CI run [50623460448](https://github.com/gouveatech/events/actions/runs/50623460448) for the tag target completed successfully: **12/12 jobs green**, including PHP 8.1–8.5 on Ubuntu and Windows, optional Core integration, Code Audit, and Git metadata.
- `composer validate --strict` passed in the package checkout after preparing the release changelog.
- The existing functional audit and CI evidence were reused; no functional files changed after `ac06615`.

## Public Packagist consumer

The read-only Packagist metadata endpoint `https://repo.packagist.org/p2/gouveatech/events.json` returned **HTTP 404** on the final check. A temporary consumer outside the development checkout, with stable constraint `^0.1.0` and no custom repositories, failed `composer require gouveatech/events:^0.1.0` because Composer could not find the package. Its manifest passed `composer validate --strict`, but no lock file could be produced; therefore `composer audit --locked`, source/dist SHA comparison, vendor autoload verification, and distributed functionality checks could not run.

The public-only combined consumer for Logging + Events + Core is also blocked because neither package was present in Packagist at the time of the check. Local checkout or VCS installation would not satisfy the mission's Packagist-only distribution requirement and was not substituted.

Packagist's package creation endpoint requires authentication with the owner's API token, and its documented package submission flow requires the account owner to submit the public repository. No token was available or used, and no credential was requested or written to disk. This is an account/registry gate, not evidence of a defect in the Events implementation. Sources: [Packagist API documentation](https://packagist.org/apidoc) and [package submission instructions](https://packagist.org/about).

## Files and publication state

- `CHANGELOG.md`: corrected the release-status sentence to distinguish the public GitHub Release from the pending Packagist registration.
- `docs/mission/GT-FRAMEWORK-009-RELEASE-FINAL.md`: this report.
- Tag `v0.1.0` and GitHub Release are public and were not moved or recreated.
- Packagist listing, dist/source references, and public functional integration remain pending owner registration and subsequent propagation.
