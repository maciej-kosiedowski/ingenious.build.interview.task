<?php

declare(strict_types=1);

namespace Modules\Invoices\Domain\Exception;

use Modules\Invoices\Domain\InvoiceId;

/**
 * No invoice exists for the given identity.
 */
final class InvoiceNotFound extends InvoiceDomainException
{
    public static function withId(InvoiceId $id): self
    {
        return new self(sprintf('Invoice %s does not exist.', $id->toString()));
    }
}
