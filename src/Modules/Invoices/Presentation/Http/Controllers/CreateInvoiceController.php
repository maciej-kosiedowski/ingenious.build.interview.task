<?php

declare(strict_types=1);

namespace Modules\Invoices\Presentation\Http\Controllers;

use Modules\Invoices\Application\CreateInvoice\CreateInvoiceHandler;
use Modules\Invoices\Application\GetInvoice\GetInvoice;
use Modules\Invoices\Application\GetInvoice\GetInvoiceHandler;
use Modules\Invoices\Presentation\Http\Requests\CreateInvoiceRequest;
use Modules\Invoices\Presentation\Http\Resources\InvoiceResourceFactory;
use Modules\Invoices\Presentation\Http\Responses\InvoiceCreatedResponse;

/**
 * `POST /api/invoices`: creates a draft invoice.
 */
final readonly class CreateInvoiceController
{
    public function __construct(
        private CreateInvoiceHandler $createInvoice,
        private GetInvoiceHandler $getInvoice,
        private InvoiceResourceFactory $resources,
    ) {}

    public function __invoke(CreateInvoiceRequest $request): InvoiceCreatedResponse
    {
        $id = $this->createInvoice->handle($request->toCommand());
        $invoice = $this->getInvoice->handle(new GetInvoice($request->actor(), $id->toString()));

        return new InvoiceCreatedResponse($this->resources->created($invoice), $this->resources->selfUrl($invoice->id));
    }
}
