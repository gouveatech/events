# Integration Guide

## Bootstrap and immutable shared dispatch

Create one registry per application configuration, add trusted listeners explicitly, freeze it, and inject a PSR dispatcher into emitters:

```php
$registry = new ListenerRegistry();
$registry->addServiceListener(OrderPlaced::class, SendReceipt::class, 'handle', priority: 20);
$registry->addSubscriber(new AuditSubscriber());
$registry->freeze();
$dispatcher = new EventDispatcher($registry);
```

Do not register or remove listeners per request on a registry shared by workers. Build a separate registry when the application configuration is different.

## Optional Core integration

When Core is installed, pass the prepared registry to `GouveaTech\Events\Core\EventsServiceProvider` and register that provider during Core bootstrap. The provider binds `ListenerRegistry`, `Psr\EventDispatcher\ListenerProviderInterface`, and `Psr\EventDispatcher\EventDispatcherInterface`. It freezes the registry during registration. If service references exist and no custom resolver was supplied, Core's container is used to resolve each target in the active scope.

The package does not add a dependency on Core. The adapter class is only usable when the consuming application has installed Core and its PSR container dependencies.

## Domain and security events

Prefer immutable, typed domain event objects. Only dispatch events after the domain action is authorized and its input is validated. The dispatcher is not an authorization boundary. Do not dispatch a privileged event directly from untrusted request fields.

## Tenant and scope boundaries

Do not place a tenant ID in a global listener object and assume the dispatcher will validate it. Use the framework's tenant and execution scope contracts in the services invoked by listeners. For long-running workers or Fibers, register service references and resolve scoped listeners during dispatch. Do not put raw tenant-specific closures into a registry shared by tenants.

## Transactions and after-commit behavior

This package dispatches immediately and synchronously at the call site. It does not know whether a database transaction exists and does not delay delivery until commit. If a listener must observe committed state, dispatch after the transaction commits or wrap dispatch in the consumer's transaction lifecycle. A durable post-commit requirement needs a separately designed outbox or queue.

## Failures and retries

The first thrown listener exception stops the current dispatch and propagates unchanged. The dispatcher does not retry or continue to later listeners. Consumers should define transaction and retry boundaries around their own operation; blindly retrying a non-idempotent listener can duplicate side effects.

## External integrations

Listeners can hand validated event data to an audit service, notification service, webhook publisher, or queue adapter. Queues, persistence, webhooks, and after-commit delivery are not implemented here. Keep external I/O and credentials in application services rather than event objects or registry introspection metadata.
