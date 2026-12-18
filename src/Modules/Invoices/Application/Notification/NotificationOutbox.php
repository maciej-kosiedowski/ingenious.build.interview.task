<?php

declare(strict_types=1);

namespace Modules\Invoices\Application\Notification;

use Modules\Invoices\Domain\InvoiceId;

/**
 * Port to the transactional outbox of invoice notifications.
 *
 * Entries are written by the invoice repository in the same transaction as the status change.
 */
interface NotificationOutbox
{
    /**
     * Atomically reserves due entries for `$leaseSeconds`, so parallel relays never claim the same entry.
     *
     * @return list<PendingNotification>
     */
    public function claimDue(\DateTimeImmutable $now, int $limit, int $leaseSeconds): array;

    public function markDispatched(string $notificationId, \DateTimeImmutable $now): void;

    public function scheduleRetry(string $notificationId, string $error, \DateTimeImmutable $availableAt): void;

    public function markFailed(string $notificationId, string $error, \DateTimeImmutable $now): void;

    /**
     * Moves failed entries back to pending and returns their number.
     */
    public function requeueFailed(\DateTimeImmutable $now): int;

    public function findInvoiceId(string $notificationId): ?InvoiceId;
}
