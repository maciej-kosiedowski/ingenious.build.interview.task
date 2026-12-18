<?php

declare(strict_types=1);

namespace Modules\Invoices\Application\Document;

use Modules\Invoices\Application\GetInvoice\InvoiceView;

/**
 * Port that renders the printable version of an invoice.
 */
interface InvoiceDocumentRenderer
{
    public function render(InvoiceView $invoice): RenderedDocument;
}
