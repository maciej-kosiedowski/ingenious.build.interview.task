<?php

declare(strict_types=1);

namespace Tests\Unit\Invoices\Fake;

use Modules\Invoices\Domain\InvoiceId;

final class OutboxEntry
{
    public const string PENDING = 'pending';

    public const string DISPATCHED = 'dispatched';

    public const string FAILED = 'failed';

    public string $status = self::PENDING;

    public ?\DateTimeImmutable $reservedUntil = null;

    public ?string $lastError = null;

    public ?\DateTimeImmutable $dispatchedAt = null;

    public ?\DateTimeImmutable $failedAt = null;

    public function __construct(
        public readonly string $id,
        public readonly InvoiceId $invoiceId,
        public int $attempts,
        public \DateTimeImmutable $availableAt,
    ) {}
}
