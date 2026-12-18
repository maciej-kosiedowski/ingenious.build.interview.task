<?php

declare(strict_types=1);

namespace Modules\Invoices\Infrastructure\Persistence;

use Illuminate\Database\ConnectionInterface;
use Illuminate\Database\Query\Builder;
use Modules\Invoices\Application\Notification\NotificationOutbox;
use Modules\Invoices\Application\Notification\PendingNotification;
use Modules\Invoices\Domain\Event\InvoiceSendRequested;
use Modules\Invoices\Domain\InvoiceId;
use Ramsey\Uuid\Uuid;

/**
 * Transactional outbox stored in the `invoice_notification_outbox` table.
 *
 * Claims use a compare-and-set update on `reserved_until` and `attempts`, so they work on every database
 * Laravel supports, including SQLite, which has no `SELECT ... FOR UPDATE SKIP LOCKED`.
 */
final readonly class DatabaseNotificationOutbox implements NotificationOutbox
{
    public const string TABLE = 'invoice_notification_outbox';

    private const string PENDING = 'pending';

    private const string DISPATCHED = 'dispatched';

    private const string FAILED = 'failed';

    public function __construct(
        private ConnectionInterface $db,
    ) {}

    /**
     * Adds an entry for the event. Call it inside the transaction that saves the invoice.
     */
    public function append(InvoiceSendRequested $event): void
    {
        $this->table()->insert([
            'id' => Uuid::uuid7()->toString(),
            'invoice_id' => $event->invoiceId->toString(),
            'status' => self::PENDING,
            'attempts' => 0,
            'available_at' => Row::formatDate($event->occurredAt()),
            'created_at' => Row::formatDate($event->occurredAt()),
        ]);
    }

    #[\Override]
    public function claimDue(\DateTimeImmutable $now, int $limit, int $leaseSeconds): array
    {
        $timestamp = Row::formatDate($now);
        $reservedUntil = Row::formatDate($now->add(new \DateInterval(sprintf('PT%dS', $leaseSeconds))));

        $candidates = $this->claimable($this->table(), $timestamp)
            ->where('available_at', '<=', $timestamp)
            ->orderBy('available_at')
            ->limit($limit)
            ->get(['id', 'invoice_id', 'attempts']);

        $claimed = [];

        foreach ($candidates as $candidate) {
            $row = Row::from($candidate);
            $attempts = $row->int('attempts') + 1;

            $updated = $this->claimable($this->table(), $timestamp)
                ->where('id', $row->string('id'))
                ->where('attempts', $row->int('attempts'))
                ->update(['reserved_until' => $reservedUntil, 'attempts' => $attempts]);

            if ($updated === 1) {
                $claimed[] = new PendingNotification(
                    $row->string('id'),
                    InvoiceId::fromString($row->string('invoice_id')),
                    $attempts,
                );
            }
        }

        return $claimed;
    }

    #[\Override]
    public function markDispatched(string $notificationId, \DateTimeImmutable $now): void
    {
        $this->table()
            ->where('id', $notificationId)
            ->where('status', '!=', self::DISPATCHED)
            ->update([
                'status' => self::DISPATCHED,
                'dispatched_at' => Row::formatDate($now),
                'reserved_until' => null,
            ]);
    }

    #[\Override]
    public function scheduleRetry(string $notificationId, string $error, \DateTimeImmutable $availableAt): void
    {
        $this->table()
            ->where('id', $notificationId)
            ->where('status', self::PENDING)
            ->update([
                'available_at' => Row::formatDate($availableAt),
                'reserved_until' => null,
                'last_error' => $error,
            ]);
    }

    #[\Override]
    public function markFailed(string $notificationId, string $error, \DateTimeImmutable $now): void
    {
        $this->table()
            ->where('id', $notificationId)
            ->where('status', self::PENDING)
            ->update([
                'status' => self::FAILED,
                'failed_at' => Row::formatDate($now),
                'reserved_until' => null,
                'last_error' => $error,
            ]);
    }

    #[\Override]
    public function requeueFailed(\DateTimeImmutable $now): int
    {
        return $this->table()
            ->where('status', self::FAILED)
            ->update([
                'status' => self::PENDING,
                'attempts' => 0,
                'available_at' => Row::formatDate($now),
                'failed_at' => null,
            ]);
    }

    #[\Override]
    public function findInvoiceId(string $notificationId): ?InvoiceId
    {
        if (! Uuid::isValid($notificationId)) {
            return null;
        }

        $row = $this->table()->where('id', strtolower($notificationId))->first(['invoice_id']);

        return $row === null ? null : InvoiceId::fromString(Row::from($row)->string('invoice_id'));
    }

    private function claimable(Builder $query, string $timestamp): Builder
    {
        return $query
            ->where('status', self::PENDING)
            ->where(static fn(Builder $reservation): Builder => $reservation
                ->whereNull('reserved_until')
                ->orWhere('reserved_until', '<=', $timestamp));
    }

    private function table(): Builder
    {
        return $this->db->table(self::TABLE);
    }
}
