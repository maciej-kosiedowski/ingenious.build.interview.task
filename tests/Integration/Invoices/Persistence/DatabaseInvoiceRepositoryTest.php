<?php

declare(strict_types=1);

namespace Tests\Integration\Invoices\Persistence;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Modules\Invoices\Domain\Customer\CustomerId;
use Modules\Invoices\Domain\Customer\CustomerName;
use Modules\Invoices\Domain\Customer\CustomerSnapshot;
use Modules\Invoices\Domain\Customer\EmailAddress;
use Modules\Invoices\Domain\Event\InvoiceSendRequested;
use Modules\Invoices\Domain\Event\InvoiceSentToClient;
use Modules\Invoices\Domain\Exception\ConcurrentInvoiceModification;
use Modules\Invoices\Domain\Exception\InvoiceNotFound;
use Modules\Invoices\Domain\Invoice;
use Modules\Invoices\Domain\InvoiceId;
use Modules\Invoices\Domain\InvoiceStatus;
use Modules\Invoices\Domain\ProductLine\ProductLine;
use Modules\Invoices\Domain\ProductLine\ProductLines;
use Modules\Invoices\Domain\ProductLine\ProductName;
use Modules\Invoices\Domain\ProductLine\Quantity;
use Modules\Invoices\Domain\ProductLine\UnitPrice;
use Modules\Invoices\Infrastructure\Persistence\DatabaseInvoiceRepository;
use Modules\Invoices\Infrastructure\Persistence\DatabaseNotificationOutbox;
use Modules\Invoices\Infrastructure\Persistence\Row;
use Money\Currency;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use Ramsey\Uuid\Rfc4122\FieldsInterface;
use Tests\TestCase;

#[CoversClass(DatabaseInvoiceRepository::class)]
#[CoversClass(Row::class)]
final class DatabaseInvoiceRepositoryTest extends TestCase
{
    private DatabaseInvoiceRepository $repository;

    private Currency $currency;

    protected function setUp(): void
    {
        parent::setUp();

        $this->repository = $this->app->make(DatabaseInvoiceRepository::class);
        $this->currency = new Currency('USD');
    }

    #[Test]
    public function itIssuesTimeOrderedUuidV7Identities(): void
    {
        $first = $this->repository->nextIdentity();
        $second = $this->repository->nextIdentity();

        $fields = $first->uuid->getFields();
        $this->assertInstanceOf(FieldsInterface::class, $fields);
        $this->assertSame(7, $fields->getVersion());
        $this->assertFalse($first->equals($second));
        $this->assertLessThan(0, strcmp($first->toString(), $second->toString()));
    }

    #[Test]
    public function itRoundTripsEveryField(): void
    {
        $createdAt = new \DateTimeImmutable('2026-12-18 11:15:30.654321', new \DateTimeZone('Europe/Warsaw'));
        $invoice = $this->draft(
            [['Galaxy', PHP_INT_MAX, PHP_INT_MAX], ['Penny', 1, 1], ['Café crème', 3, 1999]],
            customerId: '0193E5A4-7B1C-7C8E-9A2B-3C4D5E6F7A8B',
            now: $createdAt,
        );

        $this->repository->save($invoice);
        $loaded = $this->repository->get($invoice->id);

        $this->assertTrue($loaded->id->equals($invoice->id));
        $this->assertSame('Zoë Ñuñez-O’Brien & Co.', $loaded->customer->name->value);
        $this->assertSame('billing@acme.test', $loaded->customer->email->value);
        $this->assertSame('0193e5a4-7b1c-7c8e-9a2b-3c4d5e6f7a8b', $loaded->customer->reference?->value);
        $this->assertSame('USD', $loaded->currency->getCode());
        $this->assertSame(InvoiceStatus::Draft, $loaded->status);
        $this->assertSame(1, $loaded->version);
        $this->assertFalse($loaded->isNew());
        $this->assertEquals($createdAt, $loaded->createdAt);
        $this->assertEquals($createdAt, $loaded->updatedAt);
        $this->assertSame('2026-12-18 10:15:30.654321', $loaded->createdAt->format(Row::DATE_FORMAT));
        $this->assertSame('UTC', $loaded->createdAt->getTimezone()->getName());

        $lines = $loaded->productLines->toList();
        $this->assertCount(3, $lines);
        $this->assertSame([1, 2, 3], array_map(static fn(ProductLine $line): int => $line->position, $lines));
        $this->assertSame(['Galaxy', 'Penny', 'Café crème'], array_map(static fn(ProductLine $line): string => $line->name->value, $lines));
        $this->assertSame([PHP_INT_MAX, 1, 3], array_map(static fn(ProductLine $line): int => $line->quantity->value, $lines));
        $this->assertSame([PHP_INT_MAX, 1, 1999], array_map(static fn(ProductLine $line): int => $line->unitPrice->minorUnits(), $lines));
        $this->assertSame('85070591730234615847396907784232501249', $lines[0]->total->getAmount());
        $this->assertSame('85070591730234615847396907784232507247', $loaded->total->getAmount());
        $this->assertTrue($loaded->total->equals($invoice->total));
    }

    #[Test]
    public function itStoresTheRawRows(): void
    {
        $invoice = $this->draft([['Galaxy', PHP_INT_MAX, PHP_INT_MAX]]);

        $this->repository->save($invoice);

        $this->assertDatabaseHas(DatabaseInvoiceRepository::INVOICES, [
            'id' => $invoice->id->toString(),
            'customer_id' => null,
            'currency' => 'USD',
            'status' => 'draft',
            'version' => 1,
            'created_at' => '2026-12-18 10:00:00.000000',
        ]);
        $this->assertDatabaseHas(DatabaseInvoiceRepository::PRODUCT_LINES, [
            'invoice_id' => $invoice->id->toString(),
            'position' => 1,
            'product_name' => 'Galaxy',
            'quantity' => PHP_INT_MAX,
            'unit_price' => PHP_INT_MAX,
        ]);
    }

    #[Test]
    public function itRoundTripsANullCustomerIdAndNoProductLines(): void
    {
        $invoice = $this->draft([]);

        $this->repository->save($invoice);
        $loaded = $this->repository->get($invoice->id);

        $this->assertNotInstanceOf(CustomerId::class, $loaded->customer->reference);
        $this->assertTrue($loaded->productLines->isEmpty());
        $this->assertSame('0', $loaded->total->getAmount());
        $this->assertDatabaseCount(DatabaseInvoiceRepository::PRODUCT_LINES, 0);
    }

    #[Test]
    public function itKeepsTheProductLineOrderBeyondNinePositions(): void
    {
        $names = ['Zulu', 'Yankee', 'X-ray', 'Whiskey', 'Victor', 'Uniform', 'Tango', 'Sierra', 'Romeo', 'Quebec', 'Papa', 'Oscar'];
        $invoice = $this->draft(array_map(static fn(string $name): array => [$name, 1, 1], $names));

        $this->repository->save($invoice);
        $lines = $this->repository->get($invoice->id)->productLines->toList();

        $this->assertSame(range(1, 12), array_map(static fn(ProductLine $line): int => $line->position, $lines));
        $this->assertSame($names, array_map(static fn(ProductLine $line): string => $line->name->value, $lines));
    }

    #[Test]
    public function itDoesNotMixTheLinesOfDifferentInvoices(): void
    {
        $first = $this->draft([['First A', 1, 1], ['First B', 1, 1]]);
        $second = $this->draft([['Second A', 2, 2]]);

        $this->repository->save($first);
        $this->repository->save($second);

        $this->assertCount(2, $this->repository->get($first->id)->productLines);
        $this->assertSame('Second A', $this->repository->get($second->id)->productLines->toList()[0]->name->value);
    }

    #[Test]
    public function itPersistsStatusChangesAndIncrementsTheVersion(): void
    {
        $invoice = $this->draft([['Widget', 1, 100]]);
        $this->repository->save($invoice);

        $loaded = $this->repository->get($invoice->id);
        $sentAt = new \DateTimeImmutable('2026-12-18 10:05:00.5', new \DateTimeZone('UTC'));
        $loaded->send($sentAt);
        $this->repository->save($loaded);

        $sending = $this->repository->get($invoice->id);
        $this->assertSame(InvoiceStatus::Sending, $sending->status);
        $this->assertSame(2, $sending->version);
        $this->assertEquals($sentAt, $sending->updatedAt);
        $this->assertEquals($invoice->createdAt, $sending->createdAt);

        $sending->markAsSentToClient($sentAt->modify('+1 minute'));
        $this->repository->save($sending);

        $sent = $this->repository->get($invoice->id);
        $this->assertSame(InvoiceStatus::SentToClient, $sent->status);
        $this->assertSame(3, $sent->version);
    }

    #[Test]
    public function itRejectsSavingAStaleCopy(): void
    {
        $invoice = $this->draft([['Widget', 1, 100]]);
        $this->repository->save($invoice);

        $first = $this->repository->get($invoice->id);
        $second = $this->repository->get($invoice->id);
        $now = new \DateTimeImmutable('2026-12-18 10:05:00', new \DateTimeZone('UTC'));

        $first->send($now);
        $this->repository->save($first);

        $second->send($now);

        try {
            $this->repository->save($second);
            $this->fail('Saving a stale copy must fail.');
        } catch (ConcurrentInvoiceModification $exception) {
            $this->assertSame(
                sprintf('Invoice %s was changed by another request (expected version 1). Reload it and try again.', $invoice->id->toString()),
                $exception->getMessage(),
            );
        }

        $this->assertSame(2, $this->repository->get($invoice->id)->version);
        $this->assertSame(1, DB::table(DatabaseNotificationOutbox::TABLE)->where('invoice_id', $invoice->id->toString())->count());
    }

    #[Test]
    public function itRejectsSavingACopyOfADeletedInvoice(): void
    {
        $invoice = $this->draft([['Widget', 1, 100]]);
        $this->repository->save($invoice);
        $loaded = $this->repository->get($invoice->id);

        DB::table(DatabaseInvoiceRepository::INVOICES)->where('id', $invoice->id->toString())->delete();
        $loaded->send(new \DateTimeImmutable('2026-12-18 10:05:00', new \DateTimeZone('UTC')));

        $this->expectException(ConcurrentInvoiceModification::class);

        $this->repository->save($loaded);
    }

    #[Test]
    public function itAppendsAnOutboxEntryWhenTheInvoiceIsSent(): void
    {
        $invoice = $this->draft([['Widget', 1, 100]]);
        $this->repository->save($invoice);
        $this->assertDatabaseCount(DatabaseNotificationOutbox::TABLE, 0);

        $loaded = $this->repository->get($invoice->id);
        $loaded->send(new \DateTimeImmutable('2026-12-18 12:05:00.25', new \DateTimeZone('Europe/Warsaw')));
        $this->repository->save($loaded);

        $this->assertDatabaseHas(DatabaseNotificationOutbox::TABLE, [
            'invoice_id' => $invoice->id->toString(),
            'status' => 'pending',
            'attempts' => 0,
            'available_at' => '2026-12-18 11:05:00.250000',
            'created_at' => '2026-12-18 11:05:00.250000',
            'reserved_until' => null,
        ]);
    }

    #[Test]
    public function itDoesNotAppendAnOutboxEntryForDeliveryConfirmation(): void
    {
        $invoice = $this->draft([['Widget', 1, 100]]);
        $this->repository->save($invoice);
        $loaded = $this->repository->get($invoice->id);
        $loaded->send(new \DateTimeImmutable('2026-12-18 10:05:00', new \DateTimeZone('UTC')));
        $this->repository->save($loaded);

        $sending = $this->repository->get($invoice->id);
        $sending->markAsSentToClient(new \DateTimeImmutable('2026-12-18 10:06:00', new \DateTimeZone('UTC')));
        $this->repository->save($sending);

        $this->assertDatabaseCount(DatabaseNotificationOutbox::TABLE, 1);
    }

    #[Test]
    public function itPublishesTheRecordedDomainEventsAfterTheCommit(): void
    {
        Event::fake([InvoiceSendRequested::class, InvoiceSentToClient::class]);
        $repository = $this->app->make(DatabaseInvoiceRepository::class);
        $invoice = $this->draft([['Widget', 1, 100]]);
        $repository->save($invoice);

        $loaded = $repository->get($invoice->id);
        $loaded->send(new \DateTimeImmutable('2026-12-18 10:05:00', new \DateTimeZone('UTC')));
        $repository->save($loaded);

        $sending = $repository->get($invoice->id);
        $sending->markAsSentToClient(new \DateTimeImmutable('2026-12-18 10:06:00', new \DateTimeZone('UTC')));
        $repository->save($sending);

        Event::assertDispatchedTimes(InvoiceSendRequested::class, 1);
        Event::assertDispatched(
            InvoiceSentToClient::class,
            static fn(InvoiceSentToClient $event): bool => $event->invoiceId->equals($invoice->id),
        );
    }

    #[Test]
    public function itDoesNotPublishEventsWhenTheSaveFails(): void
    {
        Event::fake([InvoiceSendRequested::class]);
        $repository = $this->app->make(DatabaseInvoiceRepository::class);
        $invoice = $this->draft([['Widget', 1, 100]]);
        $repository->save($invoice);
        $stale = $repository->get($invoice->id);

        DB::table(DatabaseInvoiceRepository::INVOICES)->where('id', $invoice->id->toString())->update(['version' => 2]);
        $stale->send(new \DateTimeImmutable('2026-12-18 10:05:00', new \DateTimeZone('UTC')));

        try {
            $repository->save($stale);
            $this->fail('Saving a stale copy must fail.');
        } catch (ConcurrentInvoiceModification) {
            Event::assertNotDispatched(InvoiceSendRequested::class);
        }
    }

    #[Test]
    public function itThrowsForAnUnknownInvoice(): void
    {
        $id = InvoiceId::fromString('0193e5a4-7b1c-7c8e-9a2b-3c4d5e6f7a8b');

        $this->assertNotInstanceOf(Invoice::class, $this->repository->find($id));

        $this->expectException(InvoiceNotFound::class);
        $this->expectExceptionMessage('Invoice 0193e5a4-7b1c-7c8e-9a2b-3c4d5e6f7a8b does not exist.');

        $this->repository->get($id);
    }

    /**
     * @param list<array{string, int, int}> $lines
     */
    private function draft(array $lines, ?string $customerId = null, ?\DateTimeImmutable $now = null): Invoice
    {
        $productLines = [];

        foreach ($lines as $index => [$name, $quantity, $unitPrice]) {
            $position = $index + 1;
            $productLines[] = new ProductLine(
                $position,
                ProductName::fromString($name, $position),
                Quantity::of($quantity, $position),
                UnitPrice::ofMinorUnits($unitPrice, $this->currency, $position),
            );
        }

        return Invoice::draft(
            $this->repository->nextIdentity(),
            new CustomerSnapshot(
                CustomerName::fromString('Zoë Ñuñez-O’Brien & Co.'),
                EmailAddress::fromString('billing@acme.test'),
                $customerId === null ? null : CustomerId::fromString($customerId),
            ),
            $this->currency,
            ProductLines::of($this->currency, $productLines),
            $now ?? new \DateTimeImmutable('2026-12-18 10:00:00', new \DateTimeZone('UTC')),
        );
    }
}
