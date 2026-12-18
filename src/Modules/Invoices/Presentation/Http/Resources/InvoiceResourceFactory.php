<?php

declare(strict_types=1);

namespace Modules\Invoices\Presentation\Http\Resources;

use Illuminate\Contracts\Routing\UrlGenerator;
use Modules\Invoices\Application\GetInvoice\InvoiceView;
use Modules\Invoices\Application\Money\MoneyFormatter;
use Modules\Invoices\Domain\InvoiceStatus;

/**
 * Builds the resource of each endpoint, with hypermedia links that match the current status.
 */
final readonly class InvoiceResourceFactory
{
    public function __construct(
        private MoneyFormatter $formatter,
        private UrlGenerator $url,
    ) {}

    public function make(InvoiceView $invoice): InvoiceResource
    {
        return new InvoiceResource($invoice, $this->formatter, $this->links($invoice));
    }

    public function created(InvoiceView $invoice): CreatedInvoiceResource
    {
        return new CreatedInvoiceResource($this->make($invoice));
    }

    public function sendAccepted(InvoiceView $invoice): SendInvoiceResource
    {
        return new SendInvoiceResource($invoice, $this->links($invoice));
    }

    public function selfUrl(string $invoiceId): string
    {
        return $this->url->route('invoices.view', ['invoice' => $invoiceId]);
    }

    /**
     * @return array<string, string>
     */
    private function links(InvoiceView $invoice): array
    {
        $links = ['self' => $this->selfUrl($invoice->id)];

        if ($invoice->status === InvoiceStatus::Draft->value) {
            $links['send'] = $this->url->route('invoices.send', ['invoice' => $invoice->id]);
        }

        return $links;
    }
}
