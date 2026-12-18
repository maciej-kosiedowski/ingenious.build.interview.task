<?php

declare(strict_types=1);

namespace Modules\Invoices\Domain\Exception;

use Modules\Invoices\Domain\InvoiceId;

/**
 * The invoice content does not meet the rules for sending it to the customer.
 */
final class InvoiceCannotBeSent extends InvoiceDomainException
{
    public static function withoutProductLines(InvoiceId $id): self
    {
        return new self(sprintf('Invoice %s has no product lines, so it cannot be sent.', $id->toString()));
    }
}
