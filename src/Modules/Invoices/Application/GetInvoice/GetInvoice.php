<?php

declare(strict_types=1);

namespace Modules\Invoices\Application\GetInvoice;

use Modules\Invoices\Application\Security\Actor;

/**
 * Query: read one invoice.
 */
final readonly class GetInvoice
{
    public function __construct(
        public Actor $actor,
        public string $invoiceId,
    ) {}
}
