<?php

declare(strict_types=1);

namespace Modules\Invoices\Infrastructure\Pdf;

use Modules\Invoices\Application\GetInvoice\InvoiceView;
use Modules\Invoices\Application\GetInvoice\ProductLineView;
use Modules\Invoices\Application\Money\MoneyFormatter;

/**
 * Builds the HTML that the PDF engine renders. Every value is HTML-escaped.
 */
final readonly class InvoiceHtmlTemplate
{
    public function __construct(
        private MoneyFormatter $money,
    ) {}

    public function render(InvoiceView $invoice): string
    {
        $rows = implode('', array_map($this->row(...), $invoice->productLines));

        if ($rows === '') {
            $rows = '<tr><td colspan="5" class="empty">No product lines</td></tr>';
        }

        return <<<HTML
            <!DOCTYPE html>
            <html lang="en">
            <head>
            <meta charset="UTF-8">
            <title>Invoice {$this->e($invoice->id)}</title>
            <style>
                body { font-family: "DejaVu Sans", sans-serif; font-size: 11px; color: #1f2933; }
                h1 { font-size: 20px; margin: 0 0 4px; }
                .meta { color: #52606d; margin-bottom: 24px; }
                .customer { margin-bottom: 24px; }
                table { width: 100%; border-collapse: collapse; }
                th, td { padding: 6px 8px; border-bottom: 1px solid #d9e2ec; text-align: left; }
                th.amount, td.amount { text-align: right; }
                tfoot td { font-weight: bold; border-bottom: none; }
                .empty { text-align: center; color: #7b8794; }
            </style>
            </head>
            <body>
            <h1>Invoice</h1>
            <div class="meta">
                No. {$this->e($invoice->id)}<br>
                Status: {$this->e($invoice->status)}<br>
                Issued: {$this->e($invoice->createdAt->format('F j, Y'))}
            </div>
            <div class="customer">
                <strong>Bill to</strong><br>
                {$this->e($invoice->customerName)}<br>
                {$this->e($invoice->customerEmail)}
            </div>
            <table>
                <thead>
                    <tr>
                        <th>#</th>
                        <th>Product</th>
                        <th class="amount">Quantity</th>
                        <th class="amount">Unit price</th>
                        <th class="amount">Total</th>
                    </tr>
                </thead>
                <tbody>{$rows}</tbody>
                <tfoot>
                    <tr>
                        <td colspan="4" class="amount">Total ({$this->e($invoice->currency)})</td>
                        <td class="amount">{$this->e($this->money->format($invoice->totalPrice))}</td>
                    </tr>
                </tfoot>
            </table>
            </body>
            </html>
            HTML;
    }

    private function row(ProductLineView $line): string
    {
        return sprintf(
            '<tr><td>%d</td><td>%s</td><td class="amount">%s</td><td class="amount">%s</td><td class="amount">%s</td></tr>',
            $line->position,
            $this->e($line->productName),
            $this->e(number_format($line->quantity)),
            $this->e($this->money->format($line->unitPrice)),
            $this->e($this->money->format($line->totalUnitPrice)),
        );
    }

    private function e(string $value): string
    {
        return htmlspecialchars($value, ENT_QUOTES | ENT_SUBSTITUTE | ENT_HTML5, 'UTF-8');
    }
}
