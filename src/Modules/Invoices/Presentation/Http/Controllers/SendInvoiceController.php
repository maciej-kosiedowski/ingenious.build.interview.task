<?php

declare(strict_types=1);

namespace Modules\Invoices\Presentation\Http\Controllers;

use Modules\Invoices\Application\GetInvoice\GetInvoiceHandler;
use Modules\Invoices\Application\SendInvoice\SendInvoiceHandler;
use Modules\Invoices\Presentation\Http\Requests\SendInvoiceRequest;
use Modules\Invoices\Presentation\Http\Resources\InvoiceResourceFactory;
use Modules\Invoices\Presentation\Http\Responses\InvoiceSendAcceptedResponse;

/**
 * `POST /api/invoices/{invoice}/send`: moves a draft invoice to "sending" and queues the e-mail.
 */
final readonly class SendInvoiceController
{
    public function __construct(
        private SendInvoiceHandler $sendInvoice,
        private GetInvoiceHandler $getInvoice,
        private InvoiceResourceFactory $resources,
    ) {}

    public function __invoke(SendInvoiceRequest $request): InvoiceSendAcceptedResponse
    {
        $this->sendInvoice->handle($request->toCommand());
        $invoice = $this->getInvoice->handle($request->toQuery());

        return new InvoiceSendAcceptedResponse($this->resources->sendAccepted($invoice), $this->resources->selfUrl($invoice->id));
    }
}
