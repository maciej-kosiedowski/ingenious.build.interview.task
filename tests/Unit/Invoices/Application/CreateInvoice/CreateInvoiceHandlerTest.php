<?php

declare(strict_types=1);

namespace Tests\Unit\Invoices\Application\CreateInvoice;

use Modules\Invoices\Application\CreateInvoice\CreateInvoice;
use Modules\Invoices\Application\CreateInvoice\CreateInvoiceHandler;
use Modules\Invoices\Application\CreateInvoice\ProductLineInput;
use Modules\Invoices\Application\Security\AccessDenied;
use Modules\Invoices\Application\Security\Actor;
use Modules\Invoices\Application\Security\InvoiceAction;
use Modules\Invoices\Domain\Exception\InvalidInvoiceData;
use Modules\Invoices\Domain\InvoiceStatus;
use Modules\Invoices\Domain\ProductLine\ProductLines;
use Money\Currency;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Clock\MockClock;
use Tests\Unit\Invoices\Fake\InMemoryInvoiceRepository;
use Tests\Unit\Invoices\Fake\RecordingInvoiceAccessPolicy;

#[CoversClass(CreateInvoiceHandler::class)]
#[CoversClass(CreateInvoice::class)]
#[CoversClass(ProductLineInput::class)]
final class CreateInvoiceHandlerTest extends TestCase
{
    private InMemoryInvoiceRepository $invoices;

    private MockClock $clock;

    #[\Override]
    protected function setUp(): void
    {
        $this->invoices = new InMemoryInvoiceRepository();
        $this->clock = new MockClock('2026-12-18 10:00:00', 'UTC');
    }

    /**
     * @return iterable<string, array{string, string, ?string, list<ProductLineInput>, string}>
     */
    public static function invalidCommands(): iterable
    {
        $valid = new ProductLineInput('Widget', 1, 100);

        yield 'empty customer name' => ['', 'jane@example.com', null, [$valid], 'customer_name'];
        yield 'customer name with markup' => ['<b>Jane</b>', 'jane@example.com', null, [$valid], 'customer_name'];
        yield 'invalid email' => ['Jane', 'jane', null, [$valid], 'customer_email'];
        yield 'invalid customer id' => ['Jane', 'jane@example.com', '42', [$valid], 'customer_id'];
        yield 'empty product name on second line' => ['Jane', 'jane@example.com', null, [$valid, new ProductLineInput(' ', 1, 100)], 'product_lines.1.product_name'];
        yield 'zero quantity on second line' => ['Jane', 'jane@example.com', null, [$valid, new ProductLineInput('Gadget', 0, 100)], 'product_lines.1.quantity'];
        yield 'negative quantity' => ['Jane', 'jane@example.com', null, [new ProductLineInput('Gadget', -5, 100)], 'product_lines.0.quantity'];
        yield 'zero unit price' => ['Jane', 'jane@example.com', null, [new ProductLineInput('Gadget', 1, 0)], 'product_lines.0.unit_price'];
        yield 'negative unit price on third line' => ['Jane', 'jane@example.com', null, [$valid, $valid, new ProductLineInput('Gadget', 1, PHP_INT_MIN)], 'product_lines.2.unit_price'];
    }

    #[Test]
    public function itCreatesADraftInvoiceInTheMarketCurrency(): void
    {
        $policy = RecordingInvoiceAccessPolicy::allowing();
        $actor = Actor::user('user-1');

        $id = $this->handler($policy, new Currency('EUR'))->handle(new CreateInvoice(
            $actor,
            '  Jane Doe ',
            'jane@example.com',
            '0193E4A0-7B1C-7C3D-9E8F-123456789ABC',
            [
                new ProductLineInput('Widget', 2, 1_250),
                new ProductLineInput('Gadget', 1, 99),
            ],
        ));

        $invoice = $this->invoices->get($id);

        $this->assertSame(InvoiceStatus::Draft, $invoice->status);
        $this->assertSame('Jane Doe', $invoice->customer->name->value);
        $this->assertSame('jane@example.com', $invoice->customer->email->value);
        $this->assertSame('0193e4a0-7b1c-7c3d-9e8f-123456789abc', $invoice->customer->reference?->value);
        $this->assertSame('EUR', $invoice->currency->getCode());
        $this->assertSame('2599', $invoice->total->getAmount());
        $this->assertSame('EUR', $invoice->total->getCurrency()->getCode());
        $this->assertEquals($this->clock->now(), $invoice->createdAt);
        $this->assertEquals($this->clock->now(), $invoice->updatedAt);
        $this->assertSame(1, $this->invoices->saves);

        $lines = $invoice->productLines->toList();

        $this->assertCount(2, $lines);
        $this->assertSame(1, $lines[0]->position);
        $this->assertSame('Widget', $lines[0]->name->value);
        $this->assertSame(2, $lines[0]->quantity->value);
        $this->assertSame(1_250, $lines[0]->unitPrice->minorUnits());
        $this->assertSame(2, $lines[1]->position);
        $this->assertSame('Gadget', $lines[1]->name->value);

        $this->assertCount(1, $policy->requests);
        $this->assertSame($actor, $policy->requests[0]['actor']);
        $this->assertSame(InvoiceAction::Create, $policy->requests[0]['action']);
        $this->assertNull($policy->requests[0]['invoice']);
    }

    #[Test]
    public function itCreatesADraftWithoutCustomerReferenceAndWithoutLines(): void
    {
        $id = $this->handler()->handle(new CreateInvoice(Actor::anonymous(), 'Jane Doe', 'jane@example.com', null, []));

        $invoice = $this->invoices->get($id);

        $this->assertNull($invoice->customer->reference);
        $this->assertTrue($invoice->productLines->isEmpty());
        $this->assertSame('0', $invoice->total->getAmount());
    }

    #[Test]
    public function itKeepsTheTotalOfMaximalLinesExact(): void
    {
        $id = $this->handler()->handle(new CreateInvoice(
            Actor::anonymous(),
            'Jane Doe',
            'jane@example.com',
            null,
            [new ProductLineInput('Widget', PHP_INT_MAX, PHP_INT_MAX)],
        ));

        $this->assertSame('85070591730234615847396907784232501249', $this->invoices->get($id)->total->getAmount());
    }

    #[Test]
    public function itAcceptsTheMaximumNumberOfLines(): void
    {
        $id = $this->handler()->handle($this->commandWithLines(ProductLines::MAX_LINES));

        $this->assertCount(ProductLines::MAX_LINES, $this->invoices->get($id)->productLines);
    }

    #[Test]
    public function itRejectsMoreThanTheMaximumNumberOfLines(): void
    {
        try {
            $this->handler()->handle($this->commandWithLines(ProductLines::MAX_LINES + 1));
            $this->fail('Expected InvalidInvoiceData.');
        } catch (InvalidInvoiceData $exception) {
            $this->assertSame('product_lines', $exception->field);
        }

        $this->assertSame(0, $this->invoices->saves);
    }

    #[Test]
    public function aDenyingPolicyStopsTheUseCaseBeforeValidationAndSaving(): void
    {
        $policy = RecordingInvoiceAccessPolicy::denying();

        try {
            $this->handler($policy)->handle(new CreateInvoice(Actor::anonymous(), '', 'not-an-email', 'nope', []));
            $this->fail('Expected AccessDenied.');
        } catch (AccessDenied $exception) {
            $this->assertSame('You are not allowed to create this invoice.', $exception->getMessage());
        }

        $this->assertSame(0, $this->invoices->saves);
        $this->assertCount(1, $policy->requests);
    }

    /**
     * @param list<ProductLineInput> $lines
     */
    #[Test]
    #[DataProvider('invalidCommands')]
    public function itRejectsInvalidInput(
        string $name,
        string $email,
        ?string $customerId,
        array $lines,
        string $field,
    ): void {
        try {
            $this->handler()->handle(new CreateInvoice(Actor::anonymous(), $name, $email, $customerId, $lines));
            $this->fail('Expected InvalidInvoiceData.');
        } catch (InvalidInvoiceData $exception) {
            $this->assertSame($field, $exception->field);
        }

        $this->assertSame(0, $this->invoices->saves);
    }

    private function handler(?RecordingInvoiceAccessPolicy $policy = null, ?Currency $currency = null): CreateInvoiceHandler
    {
        return new CreateInvoiceHandler(
            $this->invoices,
            $policy ?? RecordingInvoiceAccessPolicy::allowing(),
            $this->clock,
            $currency ?? new Currency('USD'),
        );
    }

    private function commandWithLines(int $count): CreateInvoice
    {
        return new CreateInvoice(
            Actor::anonymous(),
            'Jane Doe',
            'jane@example.com',
            null,
            array_map(static fn(int $i): ProductLineInput => new ProductLineInput('Item ' . $i, 1, 100), range(1, $count)),
        );
    }
}
