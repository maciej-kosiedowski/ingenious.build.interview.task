<?php

declare(strict_types=1);

namespace Modules\Invoices\Presentation\Http\Resources;

use Modules\Invoices\Application\GetInvoice\ProductLineView;
use Modules\Invoices\Application\Money\MoneyFormatter;

/**
 * JSON representation of one invoice line.
 */
final readonly class ProductLineResource implements \JsonSerializable
{
    public function __construct(
        private ProductLineView $line,
        private MoneyFormatter $formatter,
    ) {}

    /**
     * @return array{position: int, product_name: string, quantity: int, unit_price: MoneyResource, total_unit_price: MoneyResource}
     */
    #[\Override]
    public function jsonSerialize(): array
    {
        return [
            'position' => $this->line->position,
            'product_name' => $this->line->productName,
            'quantity' => $this->line->quantity,
            'unit_price' => new MoneyResource($this->line->unitPrice, $this->formatter),
            'total_unit_price' => new MoneyResource($this->line->totalUnitPrice, $this->formatter),
        ];
    }
}
