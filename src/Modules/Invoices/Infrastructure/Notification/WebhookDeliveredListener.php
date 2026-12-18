<?php

declare(strict_types=1);

namespace Modules\Invoices\Infrastructure\Notification;

use Modules\Invoices\Application\MarkInvoiceAsSentToClient\MarkInvoiceAsSentToClient;
use Modules\Invoices\Application\MarkInvoiceAsSentToClient\MarkInvoiceAsSentToClientHandler;
use Modules\Notifications\Api\Events\WebhookDeliveredEvent;

/**
 * Inbound adapter: turns the delivery webhook event of the Notifications module into an Invoices command.
 *
 * Runs synchronously inside the webhook request. If it fails, the webhook answers with an error and the
 * provider retries; the handler is idempotent, so a retry is safe.
 */
final readonly class WebhookDeliveredListener
{
    public function __construct(
        private MarkInvoiceAsSentToClientHandler $handler,
    ) {}

    public function handle(WebhookDeliveredEvent $event): void
    {
        $this->handler->handle(new MarkInvoiceAsSentToClient($event->resourceId->toString()));
    }
}
