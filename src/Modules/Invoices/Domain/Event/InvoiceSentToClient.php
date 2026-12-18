<?php

declare(strict_types=1);

namespace Modules\Invoices\Domain\Event;

use Modules\Invoices\Domain\InvoiceId;

/**
 * The notification provider confirmed delivery of the invoice to the customer.
 */
final readonly class InvoiceSentToClient implements DomainEvent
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
