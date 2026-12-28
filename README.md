# GouveaTech Events

A synchronous PSR-14 event dispatcher for PHP 8.1 through 8.5. It is an independent package: the only runtime package dependency is `psr/event-dispatcher`. Core and Logging are not required.

## Install

```sh
composer require gouveatech/events
```

## Quick start

```php
<?php

declare(strict_types=1);

use GouveaTech\Events\EventDispatcher;
use GouveaTech\Events\ListenerRegistry;

final readonly class OrderPlaced
{
    public function __construct(public string $orderId)
    {
    }
}

$listeners = new ListenerRegistry();
$listeners->addListener(OrderPlaced::class, static function (OrderPlaced $event): void {
    // Update an in-process projection or call an application service.
}, priority: 10);
$listeners->freeze();

$events = new EventDispatcher($listeners);
$event = new OrderPlaced('order-123');
assert($events->dispatch($event) === $event);
```

The full executable example is [`examples/basic.php`](examples/basic.php). The subscriber example is [`examples/subscriber.php`](examples/subscriber.php).

## Contracts

- Dispatch is synchronous and returns the exact event object received.
- A listener is a callable with exactly one compatible event parameter. Listener return values are ignored.
- Higher integer priorities run first. Registrations with equal priority run in registration order.
- Duplicate registrations are independent and each runs; remove one by its returned registration ID.
- A stoppable event is checked before every listener.
- Registry state belongs to one `ListenerRegistry` instance. There is no static registry or process-wide listener cache.
- `freeze()` makes the registry immutable. A frozen registry is intended for application bootstrap and shared dispatch.
- Nested dispatch is supported up to a configurable per-Fiber depth limit (64 by default). Exceeding it throws `DispatchDepthExceededException`.
- Listener exceptions propagate unchanged.

Listeners may be registered for a class, parent class, interface, or enum. Every matching registration is merged by priority and then by registration order. No class scan or attribute discovery is performed.

## Optional integrations

`GouveaTech\Events\Core\EventsServiceProvider` implements Core's explicit `ServiceProvider` contract. Install Core in the consuming application to load that adapter; this package does not require Core. Build and register a `ListenerRegistry` during bootstrap. Service listener references resolve on each dispatch through Core's container, so scoped services can follow the current request, job, or Fiber scope.

Direct listener objects and closures are retained by the registry. Do not put request, tenant, user, credential, or transaction state into a dispatcher shared across scopes. Use service references resolved by the active container scope for scoped listeners. The package cannot inspect state captured inside user callables.

## Benchmarks and checks

Run `composer benchmark -- 20000` to emit JSON measurements for empty, class, interface, 1/10/100-listener, priority, stoppable, unrelated-listener (1,000 registrations for another event), and repeated dispatch cases plus registry memory. Results depend on the machine and PHP build; no cross-framework performance claim is made.

Run the complete local checks with:

```sh
composer install
composer check
```

The optional Core integration test runs when the Core autoloader is provided through `GOUVEATECH_CORE_AUTOLOAD`; otherwise PHPUnit reports that one test as skipped. Core integration can be run from a framework checkout with:

```sh
# PowerShell
$env:GOUVEATECH_CORE_AUTOLOAD = 'C:\path\to\core\vendor\autoload.php'
composer test
```

## Security boundary

This package dispatches trusted objects. It does not authenticate an emitter, authorize an event, validate tenant membership, commit transactions, persist events, enqueue work, or protect a listener that captures unsafe state. Validate and authorize external input before constructing and dispatching domain events. See [`THREAT-MODEL.md`](THREAT-MODEL.md) and [`SECURITY.md`](SECURITY.md).

## License

Version `0.2.0` is source-available under the MIT License, Commons Clause 1.0 and GouveaTech Commercial Integration and Attribution Addendum 1.0. It permits free use, study, modification, redistribution and integration into commercial software and paid SaaS products with substantial independent functionality, including where Events contributes substantially to product value. Selling or hosting Events itself, or a substantially equivalent renamed or mechanically modified package, remains restricted. Preserve original notices and identify authorship accurately. The published `v0.1.0` release remains under its original MIT terms. This is not an OSI-approved Open Source license. See [`LICENSE`](LICENSE).
