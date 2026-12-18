<?php

declare(strict_types=1);

namespace Tests\Unit\Invoices\Fake;

use Modules\Invoices\Application\Notification\NotificationOutbox;
use Modules\Invoices\Application\Notification\PendingNotification;
use Modules\Invoices\Domain\Event\InvoiceSendRequested;
use Modules\Invoices\Domain\InvoiceId;
use Ramsey\Uuid\Uuid;

final class InMemoryNotificationOutbox implements NotificationOutbox
{
    /**
     * @var list<array{now: \DateTimeImmutable, limit: int, leaseSeconds: int}>
     */
    public array $claims = [];

    /**
     * @var array<string, OutboxEntry>
     */
    private array $entries = [];

    public function append(InvoiceSendRequested $event): string
    {
        return $this->add($event->invoiceId, $event->occurredAt());
    }

    public function add(
        InvoiceId $invoiceId,
        \DateTimeImmutable $availableAt,
        int $attempts = 0,
        ?string $id = null,
    ): string {
        $id ??= Uuid::uuid7()->toString();
        $this->entries[$id] = new OutboxEntry($id, $invoiceId, $attempts, $availableAt);

        return $id;
    }

    public function entry(string $notificationId): OutboxEntry
    {
        return $this->entries[$notificationId] ?? throw new \OutOfBoundsException($notificationId);
    }

    /**
     * @return list<OutboxEntry>
     */
    public function entries(): array
    {
        return array_values($this->entries);
    }

    #[\Override]
    public function claimDue(\DateTimeImmutable $now, int $limit, int $leaseSeconds): array
    {
        $this->claims[] = ['now' => $now, 'limit' => $limit, 'leaseSeconds' => $leaseSeconds];

        $due = array_filter(
            $this->entries,
            static fn(OutboxEntry $entry): bool => $entry->status === OutboxEntry::PENDING
                && $entry->availableAt <= $now
                && (!$entry->reservedUntil instanceof \DateTimeImmutable || $entry->reservedUntil <= $now),
        );
        uasort($due, static fn(OutboxEntry $a, OutboxEntry $b): int => $a->availableAt <=> $b->availableAt);

        $claimed = [];

        foreach (array_slice($due, 0, max(0, $limit)) as $entry) {
            $entry->attempts++;
            $entry->reservedUntil = $now->add(new \DateInterval(sprintf('PT%dS', $leaseSeconds)));
            $claimed[] = new PendingNotification($entry->id, $entry->invoiceId, $entry->attempts);
        }

        return $claimed;
    }

    #[\Override]
    public function markDispatched(string $notificationId, \DateTimeImmutable $now): void
    {
        $entry = $this->entries[$notificationId] ?? null;

        if ($entry === null || $entry->status === OutboxEntry::DISPATCHED) {
            return;
        }

        $entry->status = OutboxEntry::DISPATCHED;
        $entry->dispatchedAt = $now;
        $entry->reservedUntil = null;
    }

    #[\Override]
    public function scheduleRetry(string $notificationId, string $error, \DateTimeImmutable $availableAt): void
    {
        $entry = $this->entries[$notificationId] ?? null;

        if ($entry === null || $entry->status !== OutboxEntry::PENDING) {
            return;
        }

        $entry->availableAt = $availableAt;
        $entry->reservedUntil = null;
        $entry->lastError = $error;
    }

    #[\Override]
    public function markFailed(string $notificationId, string $error, \DateTimeImmutable $now): void
    {
        $entry = $this->entries[$notificationId] ?? null;

        if ($entry === null || $entry->status !== OutboxEntry::PENDING) {
            return;
        }

        $entry->status = OutboxEntry::FAILED;
        $entry->failedAt = $now;
        $entry->reservedUntil = null;
        $entry->lastError = $error;
    }

    #[\Override]
    public function requeueFailed(\DateTimeImmutable $now): int
    {
        $requeued = 0;

        foreach ($this->entries as $entry) {
            if ($entry->status !== OutboxEntry::FAILED) {
                continue;
            }

            $entry->status = OutboxEntry::PENDING;
            $entry->attempts = 0;
            $entry->availableAt = $now;
            $entry->failedAt = null;
            $requeued++;
        }

        return $requeued;
    }

    #[\Override]
    public function findInvoiceId(string $notificationId): ?InvoiceId
    {
        return $this->entries[strtolower($notificationId)]->invoiceId ?? null;
    }
}
