<?php

declare(strict_types=1);

namespace Modules\Invoices\Application\Notification;

/**
 * Port that hands a notification to the delivery provider.
 */
interface InvoiceNotifier
{
    public function send(InvoiceNotification $notification): void;
}
