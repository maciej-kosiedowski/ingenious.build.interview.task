<?php

declare(strict_types=1);

namespace Modules\Invoices\Domain\Event;

use Modules\Invoices\Domain\InvoiceId;

/**
 * The invoice moved to "sending"; the customer must now receive the e-mail notification.
 */
final readonly class InvoiceSendRequested implements DomainEvent
{
    public function __construct(
        public InvoiceId $invoiceId,
        private \DateTimeImmutable $occurredAt,
    ) {}

    #[\Override]
    public function occurredAt(): \DateTimeImmutable
    {
        return $this->occurredAt;
    }
}
