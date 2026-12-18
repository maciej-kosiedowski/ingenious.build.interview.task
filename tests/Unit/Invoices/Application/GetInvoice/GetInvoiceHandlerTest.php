<?php

declare(strict_types=1);

namespace Tests\Unit\Invoices\Application\GetInvoice;

use Modules\Invoices\Application\GetInvoice\GetInvoice;
use Modules\Invoices\Application\GetInvoice\GetInvoiceHandler;
use Modules\Invoices\Application\GetInvoice\InvoiceView;
use Modules\Invoices\Application\GetInvoice\ProductLineView;
use Modules\Invoices\Application\Security\AccessDenied;
use Modules\Invoices\Application\Security\Actor;
use Modules\Invoices\Application\Security\InvoiceAction;
use Modules\Invoices\Domain\Exception\InvalidInvoiceData;
use Modules\Invoices\Domain\Exception\InvoiceNotFound;
use Modules\Invoices\Domain\Invoice;
use Modules\Invoices\Domain\InvoiceStatus;
use Modules\Invoices\Domain\ProductLine\ProductLines;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Tests\Unit\Invoices\Fake\InMemoryInvoiceRepository;
use Tests\Unit\Invoices\Fake\RecordingInvoiceAccessPolicy;
use Tests\Unit\Invoices\Fixture\InvoiceMother;

#[CoversClass(GetInvoiceHandler::class)]
#[CoversClass(GetInvoice::class)]
#[CoversClass(InvoiceView::class)]
#[CoversClass(ProductLineView::class)]
final class GetInvoiceHandlerTest extends TestCase
{
    private InMemoryInvoiceRepository $invoices;

    #[\Override]
    protected function setUp(): void
    {
        $this->invoices = new InMemoryInvoiceRepository();
    }

    #[Test]
    public function itReturnsAViewOfTheInvoice(): void
    {
        $invoice = InvoiceMother::withStatus(InvoiceStatus::Sending, ProductLines::of(InvoiceMother::usd(), [
            InvoiceMother::line(1, 2, 1_250),
            InvoiceMother::line(2, PHP_INT_MAX, PHP_INT_MAX),
        ]));
        $this->invoices->add($invoice);
        $policy = RecordingInvoiceAccessPolicy::allowing();
        $actor = Actor::user('user-1');

        $view = new GetInvoiceHandler($this->invoices, $policy)->handle(new GetInvoice($actor, $invoice->id->toString()));

        $this->assertSame($invoice->id->toString(), $view->id);
        $this->assertSame('sending', $view->status);
        $this->assertSame(InvoiceMother::CUSTOMER_NAME, $view->customerName);
        $this->assertSame(InvoiceMother::CUSTOMER_EMAIL, $view->customerEmail);
        $this->assertSame(InvoiceMother::CUSTOMER_ID, $view->customerId);
        $this->assertSame('USD', $view->currency);
        $this->assertSame('85070591730234615847396907784232503749', $view->totalPrice->getAmount());
        $this->assertEquals($invoice->createdAt, $view->createdAt);
        $this->assertEquals($invoice->updatedAt, $view->updatedAt);

        $this->assertCount(2, $view->productLines);
        $this->assertSame(1, $view->productLines[0]->position);
        $this->assertSame('Product 1', $view->productLines[0]->productName);
        $this->assertSame(2, $view->productLines[0]->quantity);
        $this->assertSame('1250', $view->productLines[0]->unitPrice->getAmount());
        $this->assertSame('2500', $view->productLines[0]->totalUnitPrice->getAmount());
        $this->assertSame(PHP_INT_MAX, $view->productLines[1]->quantity);
        $this->assertSame('85070591730234615847396907784232501249', $view->productLines[1]->totalUnitPrice->getAmount());

        $this->assertCount(1, $policy->requests);
        $this->assertSame($actor, $policy->requests[0]['actor']);
        $this->assertSame(InvoiceAction::View, $policy->requests[0]['action']);
        $this->assertInstanceOf(Invoice::class, $policy->requests[0]['invoice']);
        $this->assertTrue($invoice->id->equals($policy->requests[0]['invoice']->id));
    }

    #[Test]
    public function itAcceptsAnUppercaseIdentifier(): void
    {
        $invoice = InvoiceMother::draft();
        $this->invoices->add($invoice);

        $view = new GetInvoiceHandler($this->invoices, RecordingInvoiceAccessPolicy::allowing())
            ->handle(new GetInvoice(Actor::anonymous(), strtoupper($invoice->id->toString())));

        $this->assertSame($invoice->id->toString(), $view->id);
        $this->assertSame('draft', $view->status);
    }

    #[Test]
    public function aDenyingPolicyHidesTheInvoice(): void
    {
        $invoice = InvoiceMother::draft();
        $this->invoices->add($invoice);
        $policy = RecordingInvoiceAccessPolicy::denying();

        $this->expectExceptionObject(AccessDenied::to(InvoiceAction::View));

        new GetInvoiceHandler($this->invoices, $policy)->handle(new GetInvoice(Actor::anonymous(), $invoice->id->toString()));
    }

    #[Test]
    public function aMissingInvoiceIsReportedAsNotFound(): void
    {
        $this->expectException(InvoiceNotFound::class);
        $this->expectExceptionMessage('Invoice 0193e4a0-7b1c-7c3d-9e8f-123456789abc does not exist.');

        new GetInvoiceHandler($this->invoices, RecordingInvoiceAccessPolicy::allowing())
            ->handle(new GetInvoice(Actor::anonymous(), '0193e4a0-7b1c-7c3d-9e8f-123456789abc'));
    }

    #[Test]
    public function aMalformedIdentifierIsRejected(): void
    {
        $this->expectExceptionObject(InvalidInvoiceData::invoiceId('nope'));

        new GetInvoiceHandler($this->invoices, RecordingInvoiceAccessPolicy::allowing())
            ->handle(new GetInvoice(Actor::anonymous(), 'nope'));
    }
}
