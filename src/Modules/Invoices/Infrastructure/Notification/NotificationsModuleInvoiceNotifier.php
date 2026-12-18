<?php

declare(strict_types=1);

namespace Modules\Invoices\Infrastructure\Notification;

use Modules\Invoices\Application\Notification\InvoiceNotification;
use Modules\Invoices\Application\Notification\InvoiceNotifier;
use Modules\Notifications\Api\Data\NotifyData;
use Modules\Notifications\Api\NotificationFacadeInterface;
use Ramsey\Uuid\Uuid;

/**
 * Outbound adapter: delivers invoice notifications through the public API of the Notifications module.
 *
 * The notification id, not the invoice id, is the reference the provider reports back in the webhook.
 */
final readonly class NotificationsModuleInvoiceNotifier implements InvoiceNotifier
{
    public function __construct(
        private NotificationFacadeInterface $notifications,
    ) {}

    #[\Override]
    public function send(InvoiceNotification $notification): void
    {
        $this->notifications->notify(new NotifyData(
            resourceId: Uuid::fromString($notification->notificationId),
            toEmail: $notification->toEmail,
            subject: $notification->subject,
            message: $notification->message,
        ));
    }
}
