<?php

declare(strict_types=1);

namespace Modules\Invoices\Application\GetInvoice;

use Modules\Invoices\Domain\Invoice;
use Money\Money;

/**
 * Read model of an invoice, shared by the JSON and the PDF representation.
 */
final readonly class InvoiceView
{
    /**
     * @param list<ProductLineView> $productLines
     */
    public function __construct(
        public string $id,
        public string $status,
        public string $customerName,
        public string $customerEmail,
        public ?string $customerId,
        public string $currency,
        public array $productLines,
        public Money $totalPrice,
        public \DateTimeImmutable $createdAt,
        public \DateTimeImmutable $updatedAt,
    ) {}

    public static function fromInvoice(Invoice $invoice): self
    {
        return new self(
            $invoice->id->toString(),
            $invoice->status->value,
            $invoice->customer->name->value,
            $invoice->customer->email->value,
            $invoice->customer->reference?->value,
            $invoice->currency->getCode(),
            array_map(ProductLineView::fromLine(...), $invoice->productLines->toList()),
            $invoice->total,
            $invoice->createdAt,
            $invoice->updatedAt,
        );
    }
}
