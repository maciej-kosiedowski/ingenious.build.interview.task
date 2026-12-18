<?php

declare(strict_types=1);

namespace Modules\Invoices\Presentation\Http\Controllers;

use Modules\Invoices\Application\Document\InvoiceDocumentRenderer;
use Modules\Invoices\Application\GetInvoice\GetInvoiceHandler;
use Modules\Invoices\Presentation\Http\Requests\ViewInvoiceRequest;
use Modules\Invoices\Presentation\Http\Resources\InvoiceResourceFactory;
use Modules\Invoices\Presentation\Http\Responses\InvoicePdfResponse;
use Modules\Invoices\Presentation\Http\Responses\InvoiceResponse;

/**
 * `GET /api/invoices/{invoice}`: returns the invoice as JSON, or as PDF for `Accept: application/pdf`.
 */
final readonly class ViewInvoiceController
{
    public function __construct(
        private GetInvoiceHandler $getInvoice,
        private InvoiceDocumentRenderer $documents,
        private InvoiceResourceFactory $resources,
    ) {}

    public function __invoke(ViewInvoiceRequest $request): InvoiceResponse|InvoicePdfResponse
    {
        $invoice = $this->getInvoice->handle($request->toQuery());

        return $request->wantsPdf()
            ? new InvoicePdfResponse($this->documents->render($invoice))
            : new InvoiceResponse($this->resources->make($invoice));
    }
}
