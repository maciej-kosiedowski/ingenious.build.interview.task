<?php

declare(strict_types=1);

namespace Modules\Invoices\Presentation\Http\Requests;

use Modules\Invoices\Application\GetInvoice\GetInvoice;
use Modules\Invoices\Application\SendInvoice\SendInvoice;

/**
 * `POST /api/invoices/{invoice}/send`. The request has no body.
 */
final class SendInvoiceRequest extends InvoiceRequest
{
    /**
     * @return array<string, list<string>>
     */
    public function rules(): array
    {
        return [
            'invoice' => ['required', 'uuid'],
        ];
    }

    public function toCommand(): SendInvoice
    {
        return new SendInvoice($this->actor(), $this->routeString('invoice'));
    }

    public function toQuery(): GetInvoice
    {
        return new GetInvoice($this->actor(), $this->routeString('invoice'));
    }
}
