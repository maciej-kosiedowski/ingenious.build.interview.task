<?php

declare(strict_types=1);

namespace Modules\Invoices\Application\SendInvoice;

use Modules\Invoices\Application\Security\Actor;

/**
 * Command: send a draft invoice to the customer.
 */
final readonly class SendInvoice
{
    public function __construct(
        public Actor $actor,
        public string $invoiceId,
    ) {}
}
