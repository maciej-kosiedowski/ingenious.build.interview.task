<?php

declare(strict_types=1);

namespace Tests\Unit\Invoices\Infrastructure\Pdf;

use Modules\Invoices\Application\GetInvoice\InvoiceView;
use Modules\Invoices\Domain\Customer\CustomerName;
use Modules\Invoices\Domain\Customer\CustomerSnapshot;
use Modules\Invoices\Domain\Customer\EmailAddress;
use Modules\Invoices\Domain\Invoice;
use Modules\Invoices\Domain\ProductLine\ProductLine;
use Modules\Invoices\Domain\ProductLine\ProductLines;
use Modules\Invoices\Domain\ProductLine\ProductName;
use Modules\Invoices\Domain\ProductLine\Quantity;
use Modules\Invoices\Domain\ProductLine\UnitPrice;
use Modules\Invoices\Infrastructure\Pdf\InvoiceHtmlTemplate;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Tests\Unit\Invoices\Fake\FakeMoneyFormatter;
use Tests\Unit\Invoices\Fixture\InvoiceMother;

#[CoversClass(InvoiceHtmlTemplate::class)]
final class InvoiceHtmlTemplateTest extends TestCase
{
    private InvoiceHtmlTemplate $template;

    protected function setUp(): void
    {
        $this->template = new InvoiceHtmlTemplate(new FakeMoneyFormatter());
    }

    #[Test]
    public function itEscapesEveryValueTakenFromTheInvoice(): void
    {
        $invoice = Invoice::draft(
            InvoiceMother::newId(),
            new CustomerSnapshot(CustomerName::fromString("O'Brien & Sons"), EmailAddress::fromString('a&b@example.com')),
            InvoiceMother::usd(),
            ProductLines::of(InvoiceMother::usd(), [
                new ProductLine(
                    1,
                    ProductName::fromString('Tom & Jerry "DVD" \'box\'', 1),
                    Quantity::of(2, 1),
                    UnitPrice::ofMinorUnits(1_250, InvoiceMother::usd(), 1),
                ),
            ]),
            new \DateTimeImmutable('2026-12-01 09:00:00'),
        );

        $html = $this->template->render(InvoiceView::fromInvoice($invoice));

        $this->assertStringContainsString('O&apos;Brien &amp; Sons', $html);
        $this->assertStringContainsString('a&amp;b@example.com', $html);
        $this->assertStringContainsString('Tom &amp; Jerry &quot;DVD&quot; &apos;box&apos;', $html);
        $this->assertStringNotContainsString("O'Brien & Sons", $html);
        $this->assertStringNotContainsString('"DVD"', $html);
    }

    #[Test]
    public function itRendersTheInvoiceDataAndTotals(): void
    {
        $invoice = InvoiceMother::draft(InvoiceMother::lines(2));

        $html = $this->template->render(InvoiceView::fromInvoice($invoice));

        $this->assertStringContainsString($invoice->id->toString(), $html);
        $this->assertStringContainsString('Product 1', $html);
        $this->assertStringContainsString('Product 2', $html);
        $this->assertStringContainsString('USD 1250', $html);
        $this->assertStringContainsString('USD 2500', $html);
        $this->assertStringContainsString('USD 5000', $html);
    }

    #[Test]
    public function itRendersAPlaceholderRowForAnInvoiceWithoutLines(): void
    {
        $html = $this->template->render(InvoiceView::fromInvoice(InvoiceMother::draft(ProductLines::empty(InvoiceMother::usd()))));

        $this->assertStringContainsString('No product lines', $html);
        $this->assertStringContainsString('USD 0', $html);
    }
}
