<?php

declare(strict_types=1);

namespace Modules\Invoices\Domain;

use Modules\Invoices\Domain\Exception\ConcurrentInvoiceModification;
use Modules\Invoices\Domain\Exception\InvoiceNotFound;

/**
 * Collection-like access to invoice aggregates.
 */
interface InvoiceRepository
{
    /**
     * Returns a new time-ordered (UUIDv7) identity.
     */
    public function nextIdentity(): InvoiceId;

    /**
     * @throws InvoiceNotFound
     */
    public function get(InvoiceId $id): Invoice;

    public function find(InvoiceId $id): ?Invoice;

    /**
     * Saves the aggregate and its recorded events in one transaction.
     *
     * @throws ConcurrentInvoiceModification when the stored version differs from the loaded one
     */
    public function save(Invoice $invoice): void;
}
