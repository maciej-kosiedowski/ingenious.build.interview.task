<?php

declare(strict_types=1);

namespace Modules\Invoices\Infrastructure\Notification;

use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Modules\Invoices\Application\Notification\RelayInvoiceNotifications;

/**
 * Queued run of the outbox relay, requested right after an invoice moves to "sending".
 */
final class RelayInvoiceNotificationsJob implements ShouldQueue
{
    use Queueable;

    public int $tries = 1;

    public function handle(RelayInvoiceNotifications $relay): void
    {
        $relay->relay();
    }
}
