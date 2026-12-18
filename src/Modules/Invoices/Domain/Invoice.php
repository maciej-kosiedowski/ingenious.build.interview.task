<?php

declare(strict_types=1);

namespace Modules\Invoices\Domain;

use Modules\Invoices\Domain\Customer\CustomerSnapshot;
use Modules\Invoices\Domain\Event\DomainEvent;
use Modules\Invoices\Domain\Event\InvoiceSendRequested;
use Modules\Invoices\Domain\Event\InvoiceSentToClient;
use Modules\Invoices\Domain\Exception\InvalidInvoiceData;
use Modules\Invoices\Domain\Exception\InvalidInvoiceStatusTransition;
use Modules\Invoices\Domain\Exception\InvoiceCannotBeSent;
use Modules\Invoices\Domain\ProductLine\ProductLines;
use Money\Currency;
use Money\Money;

/**
 * Invoice aggregate root. It owns its product lines and guards every status change.
 */
final class Invoice
{
    /**
     * Sum of all line totals, in minor units of the invoice currency.
     */
    public Money $total {
        get => $this->productLines->total;
    }

    /**
     * @var list<DomainEvent>
     */
    private array $recordedEvents = [];

    private function __construct(
        public readonly InvoiceId $id,
        public readonly CustomerSnapshot $customer,
        public readonly Currency $currency,
        public readonly ProductLines $productLines,
        public private(set) InvoiceStatus $status,
        public readonly \DateTimeImmutable $createdAt,
        public private(set) \DateTimeImmutable $updatedAt,
        public readonly int $version,
    ) {}

    /**
     * Creates a new invoice. Every invoice starts in draft status; product lines may be empty.
     *
     * @throws InvalidInvoiceData when the lines use another currency than the invoice
     */
    public static function draft(
        InvoiceId $id,
        CustomerSnapshot $customer,
        Currency $currency,
        ProductLines $productLines,
        \DateTimeImmutable $now,
    ): self {
        if (! $productLines->total->getCurrency()->equals($currency)) {
            throw InvalidInvoiceData::currency($currency->getCode(), $productLines->total->getCurrency()->getCode());
        }

        return new self($id, $customer, $currency, $productLines, InvoiceStatus::Draft, $now, $now, 0);
    }

    /**
     * Rebuilds an invoice from storage. Does not record events.
     */
    public static function reconstitute(
        InvoiceId $id,
        CustomerSnapshot $customer,
        Currency $currency,
        ProductLines $productLines,
        InvoiceStatus $status,
        \DateTimeImmutable $createdAt,
        \DateTimeImmutable $updatedAt,
        int $version,
    ): self {
        return new self($id, $customer, $currency, $productLines, $status, $createdAt, $updatedAt, $version);
    }

    /**
     * Starts sending the invoice to the customer: draft -> sending.
     *
     * @throws InvoiceCannotBeSent when the invoice has no product lines
     * @throws InvalidInvoiceStatusTransition when the invoice is not a draft
     */
    public function send(\DateTimeImmutable $now): void
    {
        $next = InvoiceStatusMachine::transition($this->status, InvoiceStatus::Sending);

        if ($this->productLines->isEmpty()) {
            throw InvoiceCannotBeSent::withoutProductLines($this->id);
        }

        $this->status = $next;
        $this->updatedAt = $now;
        $this->recordedEvents[] = new InvoiceSendRequested($this->id, $now);
    }

    /**
     * Confirms delivery reported by the notification provider: sending -> sent-to-client.
     *
     * @throws InvalidInvoiceStatusTransition when the invoice is not in sending status
     */
    public function markAsSentToClient(\DateTimeImmutable $now): void
    {
        $this->status = InvoiceStatusMachine::transition($this->status, InvoiceStatus::SentToClient);
        $this->updatedAt = $now;
        $this->recordedEvents[] = new InvoiceSentToClient($this->id, $now);
    }

    public function isNew(): bool
    {
        return $this->version === 0;
    }

    /**
     * Returns the events recorded since the last call and forgets them.
     *
     * @return list<DomainEvent>
     */
    #[\NoDiscard]
    public function releaseEvents(): array
    {
        $events = $this->recordedEvents;
        $this->recordedEvents = [];

        return $events;
    }
}
