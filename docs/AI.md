# AI Coding Context

This package is `gouveatech/events`, a standalone synchronous PSR-14 library. Its runtime requires PHP `>=8.1 <8.6` and `psr/event-dispatcher`; Core and Logging are optional integrations and must not become base dependencies.

## Non-negotiable contracts

- Preserve `Psr\EventDispatcher\EventDispatcherInterface`, `ListenerProviderInterface`, and stoppable-event behavior.
- Dispatch the original event object synchronously and return the same object.
- Keep all registration state on explicit instances. Do not add facades, static registries, global mutable state, automatic class scanning, queues, persistence, or outbox behavior.
- Keep priority ordering deterministic and stable. Do not swallow listener exceptions.
- Keep service resolution at dispatch time so Core can respect its active execution scope.
- Treat external event data as untrusted until the consumer validates and authorizes it.

Before changing public contracts, read [`API.md`](API.md), [`ARCHITECTURE.md`](../ARCHITECTURE.md), and [`THREAT-MODEL.md`](../THREAT-MODEL.md). Run `composer check`, a benchmark smoke run, Code Audit, and git-meta before publication. Stable release/tag creation requires a separate mission.
