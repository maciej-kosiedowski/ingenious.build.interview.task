<?php

declare(strict_types=1);

namespace Modules\Invoices\Presentation\Http\Resources;

/**
 * Body of `201 Created` for `POST /api/invoices`.
 *
 * It is the full invoice representation, the same as `GET /api/invoices/{id}`, so the client does not need a
 * second request to read the totals the server calculated.
 */
final readonly class CreatedInvoiceResource implements \JsonSerializable
{
    public function __construct(
        private InvoiceResource $invoice,
    ) {}

    /**
     * @return array{data: array<string, mixed>}
     */
    #[\Override]
    public function jsonSerialize(): array
    {
        return $this->invoice->jsonSerialize();
    }
}
