<?php

declare(strict_types=1);

namespace Modules\Invoices\Domain\Exception;

use Modules\Invoices\Domain\InvoiceId;

/**
 * Another process saved the invoice after it was loaded (optimistic lock conflict).
 */
final class ConcurrentInvoiceModification extends InvoiceDomainException
{
    public static function of(InvoiceId $id, int $expectedVersion): self
    {
        return new self(sprintf(
            'Invoice %s was changed by another request (expected version %d). Reload it and try again.',
            $id->toString(),
            $expectedVersion,
        ));
    }
}
