<?php

declare(strict_types=1);

namespace Modules\Invoices\Presentation\Http\Requests;

use Modules\Invoices\Application\GetInvoice\GetInvoice;

/**
 * `GET /api/invoices/{invoice}`. The Accept header selects JSON (default) or PDF.
 */
final class ViewInvoiceRequest extends InvoiceRequest
{
    public const string PDF = 'application/pdf';

    public const string JSON = 'application/json';

    /**
     * @return array<string, list<string>>
     */
    public function rules(): array
    {
        return [
            'invoice' => ['required', 'uuid'],
        ];
    }

    public function wantsPdf(): bool
    {
        return $this->prefers([self::JSON, self::PDF]) === self::PDF;
    }

    public function toQuery(): GetInvoice
    {
        return new GetInvoice($this->actor(), $this->routeString('invoice'));
    }
}
