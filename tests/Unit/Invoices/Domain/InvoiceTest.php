<?php

declare(strict_types=1);

namespace Tests\Unit\Invoices\Domain;

use Modules\Invoices\Domain\Event\InvoiceSendRequested;
use Modules\Invoices\Domain\Event\InvoiceSentToClient;
use Modules\Invoices\Domain\Exception\InvalidInvoiceData;
use Modules\Invoices\Domain\Exception\InvalidInvoiceStatusTransition;
use Modules\Invoices\Domain\Exception\InvoiceCannotBeSent;
use Modules\Invoices\Domain\Invoice;
use Modules\Invoices\Domain\InvoiceId;
use Modules\Invoices\Domain\InvoiceStatus;
use Modules\Invoices\Domain\ProductLine\ProductLines;
use Money\Currency;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Tests\Unit\Invoices\Fixture\InvoiceMother;

#[CoversClass(Invoice::class)]
#[CoversClass(InvoiceSendRequested::class)]
#[CoversClass(InvoiceSentToClient::class)]
#[CoversClass(InvoiceCannotBeSent::class)]
final class InvoiceTest extends TestCase
{
    /**
     * @return iterable<string, array{InvoiceStatus}>
     */
    public static function nonDraftStatuses(): iterable
    {
        yield 'sending' => [InvoiceStatus::Sending];
        yield 'sent-to-client' => [InvoiceStatus::SentToClient];
    }

    /**
     * @return iterable<string, array{InvoiceStatus}>
     */
    public static function nonSendingStatuses(): iterable
    {
        yield 'draft' => [InvoiceStatus::Draft];
        yield 'sent-to-client' => [InvoiceStatus::SentToClient];
    }

    #[Test]
    public function aNewInvoiceIsADraft(): void
    {
        $id = InvoiceMother::newId();
        $customer = InvoiceMother::customer();
        $lines = InvoiceMother::lines();
        $now = new \DateTimeImmutable('2026-12-18 10:00:00');

        $invoice = Invoice::draft($id, $customer, InvoiceMother::usd(), $lines, $now);

        $this->assertSame($id, $invoice->id);
        $this->assertSame($customer, $invoice->customer);
        $this->assertSame('USD', $invoice->currency->getCode());
        $this->assertSame($lines, $invoice->productLines);
        $this->assertSame(InvoiceStatus::Draft, $invoice->status);
        $this->assertSame($now, $invoice->createdAt);
        $this->assertSame($now, $invoice->updatedAt);
        $this->assertSame(0, $invoice->version);
        $this->assertTrue($invoice->isNew());
        $this->assertSame([], $invoice->releaseEvents());
    }

    #[Test]
    public function aDraftMayHaveNoProductLines(): void
    {
        $invoice = InvoiceMother::draft(ProductLines::empty(InvoiceMother::usd()));

        $this->assertTrue($invoice->productLines->isEmpty());
        $this->assertSame('0', $invoice->total->getAmount());
    }

    #[Test]
    public function aDraftRejectsLinesInAnotherCurrency(): void
    {
        $this->expectExceptionObject(InvalidInvoiceData::currency('USD', 'EUR'));

        Invoice::draft(
            InvoiceMother::newId(),
            InvoiceMother::customer(),
            InvoiceMother::usd(),
            ProductLines::empty(new Currency('EUR')),
            new \DateTimeImmutable(),
        );
    }

    #[Test]
    public function reconstitutedInvoicesKeepTheirStateAndRecordNoEvents(): void
    {
        $id = InvoiceMother::newId();
        $createdAt = new \DateTimeImmutable('2026-12-01 09:00:00');
        $updatedAt = new \DateTimeImmutable('2026-12-02 09:00:00');

        $invoice = Invoice::reconstitute(
            $id,
            InvoiceMother::customer(),
            InvoiceMother::usd(),
            InvoiceMother::lines(),
            InvoiceStatus::Sending,
            $createdAt,
            $updatedAt,
            7,
        );

        $this->assertSame(InvoiceStatus::Sending, $invoice->status);
        $this->assertSame($createdAt, $invoice->createdAt);
        $this->assertSame($updatedAt, $invoice->updatedAt);
        $this->assertSame(7, $invoice->version);
        $this->assertFalse($invoice->isNew());
        $this->assertSame([], $invoice->releaseEvents());
    }

    #[Test]
    public function theTotalIsTheSumOfLineTotals(): void
    {
        $invoice = InvoiceMother::draft(ProductLines::of(InvoiceMother::usd(), [
            InvoiceMother::line(1, 2, 1_250),
            InvoiceMother::line(2, 1, 99),
        ]));

        $this->assertSame('2599', $invoice->total->getAmount());
        $this->assertSame('USD', $invoice->total->getCurrency()->getCode());
        $this->assertTrue($invoice->total->equals($invoice->productLines->total));
    }

    #[Test]
    public function theTotalStaysExactAbovePhpIntMax(): void
    {
        $invoice = InvoiceMother::draft(ProductLines::of(InvoiceMother::usd(), [
            InvoiceMother::line(1, PHP_INT_MAX, PHP_INT_MAX),
            InvoiceMother::line(2, PHP_INT_MAX, PHP_INT_MAX),
        ]));

        $this->assertSame('170141183460469231694793815568465002498', $invoice->total->getAmount());
    }

    #[Test]
    public function sendingADraftMovesItToSendingAndRecordsAnEvent(): void
    {
        $invoice = InvoiceMother::draft();
        $createdAt = $invoice->createdAt;
        $now = new \DateTimeImmutable('2026-12-18 12:00:00');

        $invoice->send($now);

        $this->assertSame(InvoiceStatus::Sending, $invoice->status);
        $this->assertSame($now, $invoice->updatedAt);
        $this->assertSame($createdAt, $invoice->createdAt);

        $events = $invoice->releaseEvents();

        $this->assertCount(1, $events);
        $this->assertInstanceOf(InvoiceSendRequested::class, $events[0]);
        $this->assertTrue($events[0]->invoiceId->equals($invoice->id));
        $this->assertSame($now, $events[0]->occurredAt());
    }

    #[Test]
    public function aDraftWithoutProductLinesCannotBeSent(): void
    {
        $id = InvoiceId::fromString('0193e4a0-7b1c-7c3d-9e8f-123456789abc');
        $invoice = InvoiceMother::draft(ProductLines::empty(InvoiceMother::usd()), $id);
        $updatedAt = $invoice->updatedAt;

        try {
            $invoice->send(new \DateTimeImmutable('2026-12-18 12:00:00'));
            $this->fail('Expected InvoiceCannotBeSent.');
        } catch (InvoiceCannotBeSent $exception) {
            $this->assertSame('Invoice 0193e4a0-7b1c-7c3d-9e8f-123456789abc has no product lines, so it cannot be sent.', $exception->getMessage());
        }

        $this->assertSame(InvoiceStatus::Draft, $invoice->status);
        $this->assertSame($updatedAt, $invoice->updatedAt);
        $this->assertSame([], $invoice->releaseEvents());
    }

    #[Test]
    #[DataProvider('nonDraftStatuses')]
    public function onlyADraftCanBeSent(InvoiceStatus $status): void
    {
        $invoice = InvoiceMother::withStatus($status);

        try {
            $invoice->send(new \DateTimeImmutable());
            $this->fail('Expected InvalidInvoiceStatusTransition.');
        } catch (InvalidInvoiceStatusTransition $exception) {
            $this->assertSame($status, $exception->from);
            $this->assertSame(InvoiceStatus::Sending, $exception->to);
        }

        $this->assertSame($status, $invoice->status);
        $this->assertSame([], $invoice->releaseEvents());
    }

    #[Test]
    public function theStatusRuleIsCheckedBeforeTheProductLineRule(): void
    {
        $invoice = InvoiceMother::withStatus(InvoiceStatus::Sending, ProductLines::empty(InvoiceMother::usd()));

        $this->expectException(InvalidInvoiceStatusTransition::class);

        $invoice->send(new \DateTimeImmutable());
    }

    #[Test]
    public function anInvoiceInSendingCanBeMarkedAsSentToClient(): void
    {
        $invoice = InvoiceMother::withStatus(InvoiceStatus::Sending);
        $now = new \DateTimeImmutable('2026-12-18 13:00:00');

        $invoice->markAsSentToClient($now);

        $this->assertSame(InvoiceStatus::SentToClient, $invoice->status);
        $this->assertSame($now, $invoice->updatedAt);

        $events = $invoice->releaseEvents();

        $this->assertCount(1, $events);
        $this->assertInstanceOf(InvoiceSentToClient::class, $events[0]);
        $this->assertTrue($events[0]->invoiceId->equals($invoice->id));
        $this->assertSame($now, $events[0]->occurredAt());
    }

    #[Test]
    #[DataProvider('nonSendingStatuses')]
    public function onlyAnInvoiceInSendingCanBeMarkedAsSentToClient(InvoiceStatus $status): void
    {
        $invoice = InvoiceMother::withStatus($status);
        $updatedAt = $invoice->updatedAt;

        try {
            $invoice->markAsSentToClient(new \DateTimeImmutable());
            $this->fail('Expected InvalidInvoiceStatusTransition.');
        } catch (InvalidInvoiceStatusTransition $exception) {
            $this->assertSame($status, $exception->from);
            $this->assertSame(InvoiceStatus::SentToClient, $exception->to);
        }

        $this->assertSame($status, $invoice->status);
        $this->assertSame($updatedAt, $invoice->updatedAt);
        $this->assertSame([], $invoice->releaseEvents());
    }

    #[Test]
    public function eventsAreRecordedInOrderAndReleasedOnlyOnce(): void
    {
        $invoice = InvoiceMother::draft();
        $sentAt = new \DateTimeImmutable('2026-12-18 12:00:00');
        $deliveredAt = new \DateTimeImmutable('2026-12-18 12:05:00');

        $invoice->send($sentAt);
        $invoice->markAsSentToClient($deliveredAt);

        $events = $invoice->releaseEvents();

        $this->assertCount(2, $events);
        $this->assertInstanceOf(InvoiceSendRequested::class, $events[0]);
        $this->assertInstanceOf(InvoiceSentToClient::class, $events[1]);
        $this->assertSame($sentAt, $events[0]->occurredAt());
        $this->assertSame($deliveredAt, $events[1]->occurredAt());
        $this->assertSame([], $invoice->releaseEvents());
        $this->assertSame(InvoiceStatus::SentToClient, $invoice->status);
        $this->assertSame($deliveredAt, $invoice->updatedAt);
    }
}
