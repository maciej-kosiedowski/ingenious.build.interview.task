<?php

declare(strict_types=1);

namespace Modules\Invoices\Application\CreateInvoice;

/**
 * Raw product line data of a create invoice request. Amounts are in minor units.
 */
final readonly class ProductLineInput
{
    public function __construct(
        public string $name,
        public int $quantity,
        public int $unitPrice,
    ) {}
}
