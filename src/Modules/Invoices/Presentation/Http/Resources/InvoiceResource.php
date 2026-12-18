<?php

declare(strict_types=1);

namespace Modules\Invoices\Presentation\Http\Resources;

use Modules\Invoices\Application\GetInvoice\InvoiceView;
use Modules\Invoices\Application\GetInvoice\ProductLineView;
use Modules\Invoices\Application\Money\MoneyFormatter;

/**
 * JSON representation of an invoice, wrapped in a `data` envelope.
 */
final readonly class InvoiceResource implements \JsonSerializable
{
    /**
     * @param array<string, string> $links
     */
    public function __construct(
        private InvoiceView $invoice,
        private MoneyFormatter $formatter,
        private array $links = [],
    ) {}

    /**
     * @return array{data: array<string, mixed>}
     */
    #[\Override]
    public function jsonSerialize(): array
    {
        return [
            'data' => [
                'id' => $this->invoice->id,
                'status' => $this->invoice->status,
                'customer' => [
                    'id' => $this->invoice->customerId,
                    'name' => $this->invoice->customerName,
                    'email' => $this->invoice->customerEmail,
                ],
                'currency' => $this->invoice->currency,
                'product_lines' => array_map(
                    fn(ProductLineView $line): ProductLineResource => new ProductLineResource($line, $this->formatter),
                    $this->invoice->productLines,
                ),
                'total_price' => new MoneyResource($this->invoice->totalPrice, $this->formatter),
                'created_at' => $this->invoice->createdAt->format(\DateTimeInterface::RFC3339_EXTENDED),
                'updated_at' => $this->invoice->updatedAt->format(\DateTimeInterface::RFC3339_EXTENDED),
                'links' => $this->links,
            ],
        ];
    }
}
