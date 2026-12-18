<?php

declare(strict_types=1);

namespace Modules\Invoices\Application\GetInvoice;

use Modules\Invoices\Application\Security\AccessDenied;
use Modules\Invoices\Application\Security\InvoiceAccessPolicy;
use Modules\Invoices\Application\Security\InvoiceAction;
use Modules\Invoices\Domain\Exception\InvalidInvoiceData;
use Modules\Invoices\Domain\Exception\InvoiceNotFound;
use Modules\Invoices\Domain\InvoiceId;
use Modules\Invoices\Domain\InvoiceRepository;

/**
 * Use case: read one invoice with its computed totals.
 */
final readonly class GetInvoiceHandler
{
    public function __construct(
        private InvoiceRepository $invoices,
        private InvoiceAccessPolicy $accessPolicy,
    ) {}

    /**
     * @throws AccessDenied
     * @throws InvalidInvoiceData
     * @throws InvoiceNotFound
     */
    public function handle(GetInvoice $query): InvoiceView
    {
        $invoice = $this->invoices->get(InvoiceId::fromString($query->invoiceId));

        $this->accessPolicy->authorize($query->actor, InvoiceAction::View, $invoice);

        return InvoiceView::fromInvoice($invoice);
    }
}
