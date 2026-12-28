<?php

declare(strict_types=1);

use GouveaTech\Events\Contract\EventSubscriberInterface;
use GouveaTech\Events\EventDispatcher;
use GouveaTech\Events\ListenerRegistry;
use GouveaTech\Events\ListenerSubscription;

$autoload = dirname(__DIR__) . '/vendor/autoload.php';
if (!is_file($autoload)) {
    $autoload = dirname(__DIR__, 3) . '/autoload.php';
}
require $autoload;

final class AccountOpened
{
    public function __construct(public readonly string $accountId)
    {
    }
}

final class AccountAuditSubscriber implements EventSubscriberInterface
{
    public function subscriptions(): iterable
    {
        yield ListenerSubscription::forCallable(AccountOpened::class, $this->record(...));
    }

    private function record(AccountOpened $event): void
    {
        fwrite(STDOUT, 'Audit account ' . $event->accountId . PHP_EOL);
    }
}

$registry = new ListenerRegistry();
$registry->addSubscriber(new AccountAuditSubscriber());
$registry->freeze();
(new EventDispatcher($registry))->dispatch(new AccountOpened('account-demo-001'));
