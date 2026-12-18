<?php

declare(strict_types=1);

namespace Modules\Invoices\Presentation\Http\Resources;

use Modules\Invoices\Application\GetInvoice\InvoiceView;

/**
 * Body of `202 Accepted` for `POST /api/invoices/{id}/send`.
 *
 * Describes the accepted operation only: the new status and where to poll for the final one.
 */
final readonly class SendInvoiceResource implements \JsonSerializable
{
    /**
     * @param array<string, string> $links
     */
    public function __construct(
        private InvoiceView $invoice,
        private array $links,
    ) {}

    /**
     * @return array{data: array{id: string, status: string, updated_at: string, links: array<string, string>}}
     */
    #[\Override]
    public function jsonSerialize(): array
    {
        return [
            'data' => [
                'id' => $this->invoice->id,
                'status' => $this->invoice->status,
                'updated_at' => $this->invoice->updatedAt->format(\DateTimeInterface::RFC3339_EXTENDED),
                'links' => $this->links,
            ],
        ];
    }
}
