<?php

declare(strict_types=1);

namespace Tests\Unit\Invoices\Application\Notification;

use Modules\Invoices\Application\Notification\InvoiceNotification;
use Modules\Invoices\Application\Notification\PendingNotification;
use Modules\Invoices\Application\Notification\RelayInvoiceNotifications;
use Modules\Invoices\Application\Notification\RelayResult;
use Modules\Invoices\Domain\Invoice;
use Modules\Invoices\Domain\InvoiceStatus;
use Modules\Invoices\Domain\ProductLine\ProductLines;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Psr\Log\LogLevel;
use Symfony\Component\Clock\MockClock;
use Tests\Unit\Invoices\Fake\FakeMoneyFormatter;
use Tests\Unit\Invoices\Fake\InMemoryInvoiceRepository;
use Tests\Unit\Invoices\Fake\InMemoryNotificationOutbox;
use Tests\Unit\Invoices\Fake\OutboxEntry;
use Tests\Unit\Invoices\Fake\SpyInvoiceNotifier;
use Tests\Unit\Invoices\Fake\SpyLogger;
use Tests\Unit\Invoices\Fixture\InvoiceMother;

#[CoversClass(RelayInvoiceNotifications::class)]
#[CoversClass(RelayResult::class)]
#[CoversClass(InvoiceNotification::class)]
#[CoversClass(PendingNotification::class)]
final class RelayInvoiceNotificationsTest extends TestCase
{
    private InMemoryNotificationOutbox $outbox;

    private InMemoryInvoiceRepository $invoices;

    private SpyInvoiceNotifier $notifier;

    private MockClock $clock;

    private SpyLogger $logger;

    #[\Override]
    protected function setUp(): void
    {
        $this->outbox = new InMemoryNotificationOutbox();
        $this->invoices = new InMemoryInvoiceRepository($this->outbox);
        $this->notifier = new SpyInvoiceNotifier();
        $this->clock = new MockClock('2026-12-18 10:00:00', 'UTC');
        $this->logger = new SpyLogger();
    }

    /**
     * @return iterable<string, array{InvoiceStatus}>
     */
    public static function nonSendingStatuses(): iterable
    {
        yield 'draft' => [InvoiceStatus::Draft];
        yield 'sent-to-client' => [InvoiceStatus::SentToClient];
    }

    /**
     * @return iterable<string, array{int, int}>
     */
    public static function backoff(): iterable
    {
        yield 'first attempt waits one minute' => [0, 60];
        yield 'second attempt waits two minutes' => [1, 120];
        yield 'third attempt waits four minutes' => [2, 240];
        yield 'fourth attempt waits eight minutes' => [3, 480];
    }

    /**
     * @return iterable<string, array{int}>
     */
    public static function exhaustedAttempts(): iterable
    {
        yield 'fifth attempt' => [RelayInvoiceNotifications::MAX_ATTEMPTS - 1];
        yield 'attempt beyond the limit' => [RelayInvoiceNotifications::MAX_ATTEMPTS + 2];
    }

    #[Test]
    public function itDeliversANotificationForAnInvoiceInSending(): void
    {
        $invoice = $this->storedInvoice(InvoiceStatus::Sending, ProductLines::of(InvoiceMother::usd(), [
            InvoiceMother::line(1, PHP_INT_MAX, PHP_INT_MAX),
        ]));
        $notificationId = $this->outbox->add($invoice->id, $this->clock->now());

        $result = $this->relay()->relay();

        $this->assertEquals(new RelayResult(dispatched: 1), $result);
        $this->assertCount(1, $this->notifier->sent);

        $notification = $this->notifier->sent[0];

        $this->assertSame($notificationId, $notification->notificationId);
        $this->assertSame(InvoiceMother::CUSTOMER_EMAIL, $notification->toEmail);
        $this->assertSame('Invoice ' . $invoice->id->toString(), $notification->subject);
        $this->assertSame(sprintf(
            "Hello %s,\n\nyour invoice %s for %s is ready.\n",
            InvoiceMother::CUSTOMER_NAME,
            $invoice->id->toString(),
            'USD 85070591730234615847396907784232501249',
        ), $notification->message);

        $entry = $this->outbox->entry($notificationId);

        $this->assertSame(OutboxEntry::DISPATCHED, $entry->status);
        $this->assertSame(1, $entry->attempts);
        $this->assertEquals($this->clock->now(), $entry->dispatchedAt);
        $this->assertSame([], $this->logger->records);
    }

    #[Test]
    public function itDeliversTheEntryWrittenWhenTheInvoiceWasSent(): void
    {
        $invoice = InvoiceMother::draft();
        $this->invoices->add($invoice);
        $sending = $this->invoices->get($invoice->id);
        $sending->send($this->clock->now());
        $this->invoices->save($sending);

        $result = $this->relay()->relay();

        $this->assertSame(1, $result->dispatched);
        $this->assertCount(1, $this->notifier->sent);
        $this->assertSame(OutboxEntry::DISPATCHED, $this->outbox->entries()[0]->status);
    }

    #[Test]
    public function itClaimsOneEntryAtATimeWithTheDefaultLease(): void
    {
        $result = $this->relay()->relay();

        $this->assertEquals(new RelayResult(), $result);
        $this->assertCount(1, $this->outbox->claims);
        $this->assertSame(1, $this->outbox->claims[0]['limit']);
        $this->assertSame(300, $this->outbox->claims[0]['leaseSeconds']);
        $this->assertSame(RelayInvoiceNotifications::LEASE_SECONDS, $this->outbox->claims[0]['leaseSeconds']);
        $this->assertEquals($this->clock->now(), $this->outbox->claims[0]['now']);
    }

    #[Test]
    public function itHonoursTheGivenLimit(): void
    {
        $first = $this->storedInvoice(InvoiceStatus::Sending);
        $second = $this->storedInvoice(InvoiceStatus::Sending);
        $this->outbox->add($first->id, $this->clock->now()->modify('-2 minutes'));
        $this->outbox->add($second->id, $this->clock->now()->modify('-1 minute'));

        $result = $this->relay()->relay(1);

        $this->assertSame(1, $result->dispatched);
        $this->assertCount(1, $this->outbox->claims);
        $this->assertCount(1, $this->notifier->sent);
        $this->assertSame('Invoice ' . $first->id->toString(), $this->notifier->sent[0]->subject);
    }

    #[Test]
    public function itClaimsTheNextEntryOnlyAfterTheCurrentOneIsDelivered(): void
    {
        $invoices = [$this->storedInvoice(InvoiceStatus::Sending), $this->storedInvoice(InvoiceStatus::Sending)];
        $this->outbox->add($invoices[0]->id, $this->clock->now()->modify('-2 minutes'));
        $this->outbox->add($invoices[1]->id, $this->clock->now()->modify('-1 minute'));

        $result = $this->relay()->relay();

        $this->assertSame(2, $result->dispatched);
        $this->assertCount(3, $this->outbox->claims);
        $this->assertSame([1, 1, 1], array_column($this->outbox->claims, 'limit'));
    }

    #[Test]
    public function anErrorWhileLoadingTheInvoiceCountsAsAFailedAttempt(): void
    {
        $invoice = $this->storedInvoice(InvoiceStatus::Sending);
        $id = $this->outbox->add($invoice->id, $this->clock->now()->modify('-1 minute'));
        $this->invoices->failOnFind(new \RuntimeException('Corrupted row.'));

        $result = $this->relay()->relay();

        $this->assertSame(1, $result->retried);
        $this->assertSame('pending', $this->outbox->entry($id)->status);
        $this->assertSame(1, $this->outbox->entry($id)->attempts);
        $this->assertStringContainsString('Corrupted row.', (string) $this->outbox->entry($id)->lastError);
        $this->assertSame([], $this->notifier->sent);
    }

    #[Test]
    public function aMissingInvoiceMarksTheEntryFailed(): void
    {
        $missingId = InvoiceMother::newId();
        $notificationId = $this->outbox->add($missingId, $this->clock->now());

        $result = $this->relay()->relay();

        $this->assertEquals(new RelayResult(failed: 1), $result);
        $this->assertSame([], $this->notifier->attempted);

        $entry = $this->outbox->entry($notificationId);

        $this->assertSame(OutboxEntry::FAILED, $entry->status);
        $this->assertSame('Invoice no longer exists.', $entry->lastError);
        $this->assertEquals($this->clock->now(), $entry->failedAt);

        $errors = $this->logger->recordsWithLevel(LogLevel::ERROR);

        $this->assertCount(1, $errors);
        $this->assertSame('Invoice notification dropped: invoice not found.', $errors[0]['message']);
        $this->assertSame(['notification_id' => $notificationId, 'invoice_id' => $missingId->toString(), 'attempts' => 1], $errors[0]['context']);
    }

    #[Test]
    #[DataProvider('nonSendingStatuses')]
    public function anInvoiceThatIsNotInSendingIsMarkedDispatchedWithoutSending(InvoiceStatus $status): void
    {
        $invoice = $this->storedInvoice($status);
        $notificationId = $this->outbox->add($invoice->id, $this->clock->now());

        $result = $this->relay()->relay();

        $this->assertEquals(new RelayResult(dispatched: 1), $result);
        $this->assertSame([], $this->notifier->attempted);
        $this->assertSame(OutboxEntry::DISPATCHED, $this->outbox->entry($notificationId)->status);
    }

    #[Test]
    #[DataProvider('backoff')]
    public function aFailedAttemptIsRetriedWithExponentialBackoff(int $previousAttempts, int $expectedDelayInSeconds): void
    {
        $invoice = $this->storedInvoice(InvoiceStatus::Sending);
        $notificationId = $this->outbox->add($invoice->id, $this->clock->now(), $previousAttempts);
        $this->notifier->failWith(new \RuntimeException('Provider unavailable'));

        $result = $this->relay()->relay();

        $this->assertEquals(new RelayResult(retried: 1), $result);

        $entry = $this->outbox->entry($notificationId);

        $this->assertSame(OutboxEntry::PENDING, $entry->status);
        $this->assertSame($previousAttempts + 1, $entry->attempts);
        $this->assertSame('RuntimeException: Provider unavailable', $entry->lastError);
        $this->assertNull($entry->reservedUntil);
        $this->assertEquals($this->clock->now()->modify(sprintf('+%d seconds', $expectedDelayInSeconds)), $entry->availableAt);

        $warnings = $this->logger->recordsWithLevel(LogLevel::WARNING);

        $this->assertCount(1, $warnings);
        $this->assertSame('Invoice notification failed, retry scheduled.', $warnings[0]['message']);
        $this->assertSame([
            'notification_id' => $notificationId,
            'invoice_id' => $invoice->id->toString(),
            'attempts' => $previousAttempts + 1,
            'error' => 'RuntimeException: Provider unavailable',
        ], $warnings[0]['context']);
    }

    #[Test]
    #[DataProvider('exhaustedAttempts')]
    public function anAttemptAtOrAboveTheLimitMarksTheEntryFailed(int $previousAttempts): void
    {
        $invoice = $this->storedInvoice(InvoiceStatus::Sending);
        $notificationId = $this->outbox->add($invoice->id, $this->clock->now(), $previousAttempts);
        $this->notifier->failWith(new \LogicException('Mailbox rejected'));

        $result = $this->relay()->relay();

        $this->assertEquals(new RelayResult(failed: 1), $result);

        $entry = $this->outbox->entry($notificationId);

        $this->assertSame(OutboxEntry::FAILED, $entry->status);
        $this->assertSame('LogicException: Mailbox rejected', $entry->lastError);
        $this->assertEquals($this->clock->now(), $entry->failedAt);

        $errors = $this->logger->recordsWithLevel(LogLevel::ERROR);

        $this->assertCount(1, $errors);
        $this->assertSame('Invoice notification failed permanently.', $errors[0]['message']);
        $this->assertSame('LogicException: Mailbox rejected', $errors[0]['context']['error'] ?? null);
    }

    #[Test]
    public function aPersistentlyFailingNotificationIsRetriedUntilMaxAttemptsThenFailed(): void
    {
        $invoice = $this->storedInvoice(InvoiceStatus::Sending);
        $notificationId = $this->outbox->add($invoice->id, $this->clock->now());
        $this->notifier->failWith(new \RuntimeException('down'));
        $relay = $this->relay();
        $results = [];

        foreach ([60, 120, 240, 480] as $delay) {
            $results[] = $relay->relay();
            $this->clock->sleep($delay - 1);
            $this->assertEquals(new RelayResult(), $relay->relay());
            $this->clock->sleep(1);
        }

        $results[] = $relay->relay();

        $this->assertEquals([
            new RelayResult(retried: 1),
            new RelayResult(retried: 1),
            new RelayResult(retried: 1),
            new RelayResult(retried: 1),
            new RelayResult(failed: 1),
        ], $results);
        $this->assertSame(RelayInvoiceNotifications::MAX_ATTEMPTS, $this->outbox->entry($notificationId)->attempts);
        $this->assertSame(OutboxEntry::FAILED, $this->outbox->entry($notificationId)->status);
        $this->assertCount(RelayInvoiceNotifications::MAX_ATTEMPTS, $this->notifier->attempted);
        $this->assertCount(4, $this->logger->recordsWithLevel(LogLevel::WARNING));
        $this->assertCount(1, $this->logger->recordsWithLevel(LogLevel::ERROR));

        $this->clock->sleep(3600);

        $this->assertEquals(new RelayResult(), $relay->relay());
    }

    #[Test]
    public function aRequeuedEntryIsDeliveredOnceTheProviderRecovers(): void
    {
        $invoice = $this->storedInvoice(InvoiceStatus::Sending);
        $notificationId = $this->outbox->add($invoice->id, $this->clock->now(), RelayInvoiceNotifications::MAX_ATTEMPTS - 1);
        $this->notifier->failWith(new \RuntimeException('down'));
        $relay = $this->relay();

        $this->assertSame(1, $relay->relay()->failed);

        $this->notifier->recover();
        $this->assertSame(1, $this->outbox->requeueFailed($this->clock->now()));

        $this->assertEquals(new RelayResult(dispatched: 1), $relay->relay());
        $this->assertSame(OutboxEntry::DISPATCHED, $this->outbox->entry($notificationId)->status);
    }

    #[Test]
    public function itAggregatesTheOutcomeOfABatch(): void
    {
        $delivered = $this->storedInvoice(InvoiceStatus::Sending);
        $alreadySent = $this->storedInvoice(InvoiceStatus::SentToClient);
        $this->outbox->add($delivered->id, $this->clock->now()->modify('-3 minutes'));
        $this->outbox->add($alreadySent->id, $this->clock->now()->modify('-2 minutes'));
        $this->outbox->add(InvoiceMother::newId(), $this->clock->now()->modify('-1 minute'));
        $this->outbox->add($delivered->id, $this->clock->now()->modify('+1 minute'));

        $result = $this->relay()->relay();

        $this->assertEquals(new RelayResult(dispatched: 2, failed: 1), $result);
        $this->assertCount(1, $this->notifier->sent);
    }

    #[Test]
    public function relayResultCountersAreImmutable(): void
    {
        $empty = new RelayResult();

        $result = $empty->withDispatched()->withDispatched()->withRetried()->withFailed();

        $this->assertEquals(new RelayResult(0, 0, 0), $empty);
        $this->assertEquals(new RelayResult(2, 1, 1), $result);
    }

    private function relay(): RelayInvoiceNotifications
    {
        return new RelayInvoiceNotifications(
            $this->outbox,
            $this->invoices,
            $this->notifier,
            new FakeMoneyFormatter(),
            $this->clock,
            $this->logger,
        );
    }

    private function storedInvoice(InvoiceStatus $status, ?ProductLines $lines = null): Invoice
    {
        $invoice = InvoiceMother::withStatus($status, $lines);
        $this->invoices->add($invoice);

        return $invoice;
    }
}
