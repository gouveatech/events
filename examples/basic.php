<?php

declare(strict_types=1);

use GouveaTech\Events\EventDispatcher;
use GouveaTech\Events\ListenerRegistry;

require dirname(__DIR__) . '/vendor/autoload.php';

final class InvoiceIssued
{
    public function __construct(public readonly string $invoiceId)
    {
    }
}

$registry = new ListenerRegistry();
$registry->addListener(InvoiceIssued::class, static function (InvoiceIssued $event): void {
    fwrite(STDOUT, 'Observed invoice ' . $event->invoiceId . PHP_EOL);
}, priority: 10);
$registry->freeze();

$dispatcher = new EventDispatcher($registry);
$event = new InvoiceIssued('invoice-demo-001');
if ($dispatcher->dispatch($event) !== $event) {
    throw new RuntimeException('PSR-14 requires the original event object to be returned.');
}
