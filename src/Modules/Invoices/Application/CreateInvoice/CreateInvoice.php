<?php

declare(strict_types=1);

namespace Modules\Invoices\Application\CreateInvoice;

use Modules\Invoices\Application\Security\Actor;

/**
 * Command: create a draft invoice. The status is not part of the input, because every invoice starts as a draft.
 */
final readonly class CreateInvoice
{
    /**
     * @param list<ProductLineInput> $productLines
     */
    public function __construct(
        public Actor $actor,
        public string $customerName,
        public string $customerEmail,
        public ?string $customerId,
        public array $productLines,
    ) {}
}
