<?php

declare(strict_types=1);

namespace Modules\Invoices\Infrastructure\Notification;

use Illuminate\Contracts\Bus\Dispatcher;
use Modules\Invoices\Application\Notification\NotificationRelayTrigger;
use Psr\Log\LoggerInterface;

/**
 * Queues a relay job after the current transaction commits.
 *
 * A queue outage must not fail the request: the outbox entry is already committed and the scheduled relay
 * picks it up, so the error is only logged.
 */
final readonly class QueueNotificationRelayTrigger implements NotificationRelayTrigger
{
    public function __construct(
        private Dispatcher $bus,
        private LoggerInterface $logger,
    ) {}

    #[\Override]
    public function requestRelay(): void
    {
        try {
            $this->bus->dispatch(new RelayInvoiceNotificationsJob()->afterCommit());
        } catch (\Throwable $exception) {
            $this->logger->warning('Could not queue the invoice notification relay; the scheduler will retry.', [
                'error' => $exception->getMessage(),
            ]);
        }
    }
}
