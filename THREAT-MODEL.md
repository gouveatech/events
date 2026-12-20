# Threat Model

## Assets

- Event object contents, including domain data and any identifiers held by application events.
- Listener and container instances, including request, tenant, user, credential, and transaction scoped state.
- Event delivery order and the caller's control flow after dispatch.

## Trust boundaries

The package trusts the caller that dispatches an object and the application code that registers listeners. Event classes, closures, invokable objects, service IDs, and subscriber declarations are supplied by the application bootstrap. The package does not discover classes from input or load listener names received from HTTP, jobs, or tenant data.

## Threats and controls

| Threat | Control in this package | Consumer responsibility |
|---|---|---|
| Unauthorized external data is dispatched as a privileged event | No automatic event discovery; registrations are explicit | Authenticate, validate, and authorize before creating or dispatching domain events |
| Listener captures tenant or request state in a shared registry | No global registry; service references resolve per dispatch | Use scoped DI references; avoid closures and objects that capture request state |
| Cross-tenant listener reuse | No tenant context is cached by the library | Bind the dispatcher and tenant listeners to correct application scopes and verify tenant membership in domain services |
| Infinite recursive dispatch | Per-Fiber nested depth limit, restored in `finally` | Model event reactions to avoid cycles; tune the limit only for known bounded workflows |
| Registry changes during callback alter current iteration | Provider snapshots matching descriptors and resolver before callbacks begin | Freeze during bootstrap for shared use; mutations apply to later and nested dispatches |
| Malformed listener signature | Callable shape and event type are checked during registration; resolved service callables are checked before invocation | Keep event and listener contracts in source control and run tests |
| Listener failure is hidden | Listener exceptions propagate unchanged and stop the dispatch | Handle failures at an application boundary; do not assume later listeners ran |
| Introspection leaks captured values | `describe()` returns metadata, not callable objects or closure captures | Avoid secrets in service IDs and event type names; do not expose stack traces publicly |
| Memory grows with listener registrations | No static registry; the per-registry match cache holds at most 256 event classes, stores only registration descriptors, and is cleared on every change; removal and freeze are available | Bound dynamic registration and create a registry per application configuration, not per event |
| Fiber interleaving corrupts recursion accounting | Depth is stored per Fiber in a `WeakMap`; entries disappear with the Fiber | Listener objects themselves must be safe for the scope in which they are registered |
| Recursion through newly created Fibers escapes the depth limit | None possible: PHP exposes no parent-Fiber relationship, so a Fiber started by a listener begins with its own depth (proven by `AdversarialAuditTest`) | Do not start a Fiber that re-dispatches the same event from inside a listener; bound such patterns in the application |

## Known limits

The package cannot inspect arbitrary callable state, prove tenant authorization, force transaction boundaries, guarantee listener idempotency, or ensure that a consumer registers a scoped service instead of a singleton. It does not provide persistence, queueing, retry, isolation from a compromised listener, or after-commit guarantees.
