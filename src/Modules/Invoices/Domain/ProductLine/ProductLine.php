<?php

declare(strict_types=1);

namespace Modules\Invoices\Domain\ProductLine;

use Money\Money;

/**
 * One line of an invoice. The line total is computed, never stored.
 *
 * Money arithmetic works on numeric strings, so `quantity x unit price` stays exact above PHP_INT_MAX.
 */
final readonly class ProductLine
{
    public Money $total;

    public function __construct(
        public int $position,
        public ProductName $name,
        public Quantity $quantity,
        public UnitPrice $unitPrice,
    ) {
        $this->total = $unitPrice->money->multiply((string) $quantity->value);
    }
}
