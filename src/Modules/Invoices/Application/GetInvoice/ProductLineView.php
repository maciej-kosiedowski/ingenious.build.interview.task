<?php

declare(strict_types=1);

namespace Modules\Invoices\Application\GetInvoice;

use Modules\Invoices\Domain\ProductLine\ProductLine;
use Money\Money;

/**
 * Read model of one invoice line.
 */
final readonly class ProductLineView
{
    public function __construct(
        public int $position,
        public string $productName,
        public int $quantity,
        public Money $unitPrice,
        public Money $totalUnitPrice,
    ) {}

    public static function fromLine(ProductLine $line): self
    {
        return new self(
            $line->position,
            $line->name->value,
            $line->quantity->value,
            $line->unitPrice->money,
            $line->total,
        );
    }
}
