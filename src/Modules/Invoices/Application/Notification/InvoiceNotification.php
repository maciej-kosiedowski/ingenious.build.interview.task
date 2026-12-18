<?php

declare(strict_types=1);

namespace Modules\Invoices\Application\Notification;

/**
 * E-mail notification about an invoice. The notification id is the reference the provider reports back.
 */
final readonly class InvoiceNotification
{
    public function __construct(
        public string $notificationId,
        public string $toEmail,
        public string $subject,
        public string $message,
    ) {}
}
