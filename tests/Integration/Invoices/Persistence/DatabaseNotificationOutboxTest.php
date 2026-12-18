<?php

declare(strict_types=1);

namespace Tests\Integration\Invoices\Persistence;

use Illuminate\Support\Facades\DB;
use Modules\Invoices\Application\Notification\PendingNotification;
use Modules\Invoices\Domain\Customer\CustomerName;
use Modules\Invoices\Domain\Customer\CustomerSnapshot;
use Modules\Invoices\Domain\Customer\EmailAddress;
use Modules\Invoices\Domain\Event\InvoiceSendRequested;
use Modules\Invoices\Domain\Invoice;
use Modules\Invoices\Domain\InvoiceId;
use Modules\Invoices\Domain\ProductLine\ProductLine;
use Modules\Invoices\Domain\ProductLine\ProductLines;
use Modules\Invoices\Domain\ProductLine\ProductName;
use Modules\Invoices\Domain\ProductLine\Quantity;
use Modules\Invoices\Domain\ProductLine\UnitPrice;
use Modules\Invoices\Infrastructure\Persistence\DatabaseInvoiceRepository;
use Modules\Invoices\Infrastructure\Persistence\DatabaseNotificationOutbox;
use Money\Currency;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use Ramsey\Uuid\Uuid;
use Tests\TestCase;

#[CoversClass(DatabaseNotificationOutbox::class)]
final class DatabaseNotificationOutboxTest extends TestCase
{
    private const int LEASE = 300;

    private DatabaseNotificationOutbox $outbox;

    private DatabaseInvoiceRepository $repository;

    private \DateTimeImmutable $now;

    protected function setUp(): void
    {
        parent::setUp();

        $this->outbox = $this->app->make(DatabaseNotificationOutbox::class);
        $this->repository = $this->app->make(DatabaseInvoiceRepository::class);
        $this->now = new \DateTimeImmutable('2026-12-18 10:00:00', new \DateTimeZone('UTC'));
    }

    #[Test]
    public function itAppendsAPendingEntry(): void
    {
        $invoiceId = $this->storeInvoice();
        $occurredAt = new \DateTimeImmutable('2026-12-18 11:30:00.123456', new \DateTimeZone('Europe/Warsaw'));

        $this->outbox->append(new InvoiceSendRequested($invoiceId, $occurredAt));

        $entry = $this->soleEntry();
        $this->assertIsString($entry['id']);
        $this->assertTrue(Uuid::isValid($entry['id']));
        $this->assertSame($invoiceId->toString(), $entry['invoice_id']);
        $this->assertSame('pending', $entry['status']);
        $this->assertSame(0, $entry['attempts']);
        $this->assertSame('2026-12-18 10:30:00.123456', $entry['available_at']);
        $this->assertSame('2026-12-18 10:30:00.123456', $entry['created_at']);
        $this->assertNull($entry['reserved_until']);
        $this->assertNull($entry['last_error']);
        $this->assertNull($entry['dispatched_at']);
        $this->assertNull($entry['failed_at']);
    }

    #[Test]
    public function itAppendsTheEntryInTheTransactionThatSendsTheInvoice(): void
    {
        $invoiceId = $this->sendInvoice();

        $entry = $this->soleEntry();
        $this->assertSame($invoiceId->toString(), $entry['invoice_id']);
        $this->assertSame('pending', $entry['status']);
        $this->assertSame('2026-12-18 10:00:00.000000', $entry['available_at']);
    }

    #[Test]
    public function itClaimsDueEntriesAndReservesThem(): void
    {
        $invoiceId = $this->sendInvoice();

        $claimed = $this->outbox->claimDue($this->now, 10, self::LEASE);

        $this->assertCount(1, $claimed);
        $this->assertContainsOnlyInstancesOf(PendingNotification::class, $claimed);
        $this->assertSame($this->soleEntry()['id'], $claimed[0]->notificationId);
        $this->assertTrue($invoiceId->equals($claimed[0]->invoiceId));
        $this->assertSame(1, $claimed[0]->attempts);

        $entry = $this->soleEntry();
        $this->assertSame(1, $entry['attempts']);
        $this->assertSame('2026-12-18 10:05:00.000000', $entry['reserved_until']);
        $this->assertSame('pending', $entry['status']);
    }

    #[Test]
    public function aSecondClaimDoesNotReturnReservedEntries(): void
    {
        $this->sendInvoice();

        $this->assertCount(1, $this->outbox->claimDue($this->now, 10, self::LEASE));
        $this->assertSame([], $this->outbox->claimDue($this->now, 10, self::LEASE));
        $this->assertSame([], $this->outbox->claimDue($this->now->modify('+299 seconds'), 10, self::LEASE));
        $this->assertSame(1, $this->soleEntry()['attempts']);
    }

    #[Test]
    public function itReclaimsAnEntryOnceTheLeaseExpires(): void
    {
        $this->sendInvoice();
        $this->outbox->claimDue($this->now, 10, self::LEASE);

        $reclaimed = $this->outbox->claimDue($this->now->modify('+300 seconds'), 10, self::LEASE);

        $this->assertCount(1, $reclaimed);
        $this->assertSame(2, $reclaimed[0]->attempts);
        $this->assertSame('2026-12-18 10:10:00.000000', $this->soleEntry()['reserved_until']);
    }

    #[Test]
    public function itDoesNotClaimEntriesThatAreNotDueYet(): void
    {
        $this->sendInvoice($this->now->modify('+1 second'));

        $this->assertSame([], $this->outbox->claimDue($this->now, 10, self::LEASE));
        $this->assertCount(1, $this->outbox->claimDue($this->now->modify('+1 second'), 10, self::LEASE));
    }

    #[Test]
    public function itClaimsTheOldestEntriesUpToTheLimit(): void
    {
        $third = $this->sendInvoice($this->now->modify('-1 second'));
        $first = $this->sendInvoice($this->now->modify('-3 seconds'));
        $second = $this->sendInvoice($this->now->modify('-2 seconds'));

        $claimed = $this->outbox->claimDue($this->now, 2, self::LEASE);

        $this->assertCount(2, $claimed);
        $this->assertTrue($first->equals($claimed[0]->invoiceId));
        $this->assertTrue($second->equals($claimed[1]->invoiceId));

        $rest = $this->outbox->claimDue($this->now, 2, self::LEASE);
        $this->assertCount(1, $rest);
        $this->assertTrue($third->equals($rest[0]->invoiceId));
    }

    #[Test]
    public function itMarksAnEntryAsDispatchedOnlyOnce(): void
    {
        $this->sendInvoice();
        $id = $this->claimSole();

        $this->outbox->markDispatched($id, $this->now->modify('+5 seconds'));
        $this->outbox->markDispatched($id, $this->now->modify('+1 hour'));

        $entry = $this->soleEntry();
        $this->assertSame('dispatched', $entry['status']);
        $this->assertSame('2026-12-18 10:00:05.000000', $entry['dispatched_at']);
        $this->assertNull($entry['reserved_until']);
        $this->assertSame([], $this->outbox->claimDue($this->now->modify('+1 day'), 10, self::LEASE));
    }

    #[Test]
    public function itSchedulesARetry(): void
    {
        $this->sendInvoice();
        $id = $this->claimSole();
        $retryAt = $this->now->modify('+60 seconds');

        $this->outbox->scheduleRetry($id, 'RuntimeException: timeout', $retryAt);

        $entry = $this->soleEntry();
        $this->assertSame('pending', $entry['status']);
        $this->assertSame(1, $entry['attempts']);
        $this->assertSame('2026-12-18 10:01:00.000000', $entry['available_at']);
        $this->assertNull($entry['reserved_until']);
        $this->assertSame('RuntimeException: timeout', $entry['last_error']);

        $this->assertSame([], $this->outbox->claimDue($this->now->modify('+59 seconds'), 10, self::LEASE));

        $claimed = $this->outbox->claimDue($retryAt, 10, self::LEASE);
        $this->assertCount(1, $claimed);
        $this->assertSame(2, $claimed[0]->attempts);
    }

    #[Test]
    public function itMarksAnEntryAsFailed(): void
    {
        $this->sendInvoice();
        $id = $this->claimSole();

        $this->outbox->markFailed($id, 'RuntimeException: rejected', $this->now->modify('+2 seconds'));

        $entry = $this->soleEntry();
        $this->assertSame('failed', $entry['status']);
        $this->assertSame('2026-12-18 10:00:02.000000', $entry['failed_at']);
        $this->assertSame('RuntimeException: rejected', $entry['last_error']);
        $this->assertNull($entry['reserved_until']);
        $this->assertSame([], $this->outbox->claimDue($this->now->modify('+1 day'), 10, self::LEASE));
    }

    #[Test]
    public function itDoesNotRetryOrFailADispatchedEntry(): void
    {
        $this->sendInvoice();
        $id = $this->claimSole();
        $this->outbox->markDispatched($id, $this->now);

        $this->outbox->scheduleRetry($id, 'late error', $this->now->modify('+1 hour'));
        $this->outbox->markFailed($id, 'late error', $this->now->modify('+1 hour'));

        $entry = $this->soleEntry();
        $this->assertSame('dispatched', $entry['status']);
        $this->assertSame('2026-12-18 10:00:00.000000', $entry['available_at']);
        $this->assertNull($entry['last_error']);
        $this->assertNull($entry['failed_at']);
    }

    #[Test]
    public function itRequeuesOnlyFailedEntries(): void
    {
        $failed = $this->sendInvoice();
        $dispatched = $this->sendInvoice();
        $pending = $this->sendInvoice();
        $this->outbox->markFailed($this->entryId($failed), 'error', $this->now);
        $this->outbox->markDispatched($this->entryId($dispatched), $this->now);

        $requeued = $this->outbox->requeueFailed($this->now->modify('+1 hour'));

        $this->assertSame(1, $requeued);
        $entry = $this->entry($failed);
        $this->assertSame('pending', $entry['status']);
        $this->assertSame(0, $entry['attempts']);
        $this->assertSame('2026-12-18 11:00:00.000000', $entry['available_at']);
        $this->assertNull($entry['failed_at']);
        $this->assertSame('dispatched', $this->entry($dispatched)['status']);
        $this->assertSame('pending', $this->entry($pending)['status']);
        $this->assertSame(0, $this->outbox->requeueFailed($this->now->modify('+2 hours')));

        $reclaimed = $this->outbox->claimDue($this->now->modify('+1 hour'), 10, self::LEASE);
        $this->assertCount(2, $reclaimed);
    }

    #[Test]
    public function itFindsTheInvoiceOfANotification(): void
    {
        $invoiceId = $this->sendInvoice();
        $notificationId = $this->entryId($invoiceId);

        $this->assertTrue($invoiceId->equals($this->outbox->findInvoiceId($notificationId) ?? self::fail('Not found.')));
        $this->assertTrue($invoiceId->equals($this->outbox->findInvoiceId(strtoupper($notificationId)) ?? self::fail('Not found.')));
        $this->assertNotInstanceOf(InvoiceId::class, $this->outbox->findInvoiceId('0193e5a4-7b1c-7c8e-9a2b-3c4d5e6f7a8b'));
        $this->assertNotInstanceOf(InvoiceId::class, $this->outbox->findInvoiceId($invoiceId->toString()));
        $this->assertNotInstanceOf(InvoiceId::class, $this->outbox->findInvoiceId('not-a-uuid'));
        $this->assertNotInstanceOf(InvoiceId::class, $this->outbox->findInvoiceId(''));
    }

    private function storeInvoice(): InvoiceId
    {
        $currency = new Currency('USD');
        $invoice = Invoice::draft(
            $this->repository->nextIdentity(),
            new CustomerSnapshot(CustomerName::fromString('Acme Corporation'), EmailAddress::fromString('billing@acme.test')),
            $currency,
            ProductLines::of($currency, [
                new ProductLine(1, ProductName::fromString('Widget', 1), Quantity::of(1, 1), UnitPrice::ofMinorUnits(100, $currency, 1)),
            ]),
            $this->now,
        );
        $this->repository->save($invoice);

        return $invoice->id;
    }

    private function sendInvoice(?\DateTimeImmutable $at = null): InvoiceId
    {
        $id = $this->storeInvoice();
        $invoice = $this->repository->get($id);
        $invoice->send($at ?? $this->now);
        $this->repository->save($invoice);

        return $id;
    }

    private function claimSole(): string
    {
        $claimed = $this->outbox->claimDue($this->now, 10, self::LEASE);
        $this->assertCount(1, $claimed);

        return $claimed[0]->notificationId;
    }

    /**
     * @return array<string, mixed>
     */
    private function soleEntry(): array
    {
        return get_object_vars(DB::table(DatabaseNotificationOutbox::TABLE)->sole());
    }

    /**
     * @return array<string, mixed>
     */
    private function entry(InvoiceId $invoiceId): array
    {
        return get_object_vars(DB::table(DatabaseNotificationOutbox::TABLE)->where('invoice_id', $invoiceId->toString())->sole());
    }

    private function entryId(InvoiceId $invoiceId): string
    {
        $id = $this->entry($invoiceId)['id'];
        $this->assertIsString($id);

        return $id;
    }
}
