<?php

declare(strict_types=1);

namespace Modules\Invoices\Application\Notification;

use Modules\Invoices\Domain\InvoiceId;

/**
 * Outbox entry claimed for delivery. Attempts include the current one.
 */
final readonly class PendingNotification
{
    public function __construct(
        public string $notificationId,
        public InvoiceId $invoiceId,
        public int $attempts,
    ) {}
}
