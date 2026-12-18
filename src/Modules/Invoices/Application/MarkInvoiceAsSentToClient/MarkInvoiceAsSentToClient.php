<?php

declare(strict_types=1);

namespace Modules\Invoices\Application\MarkInvoiceAsSentToClient;

/**
 * Command: the notification provider reported delivery of a notification.
 */
final readonly class MarkInvoiceAsSentToClient
{
    public function __construct(
        public string $notificationId,
    ) {}
}
