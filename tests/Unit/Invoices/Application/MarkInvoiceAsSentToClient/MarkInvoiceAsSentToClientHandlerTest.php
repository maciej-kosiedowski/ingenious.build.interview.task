<?php

declare(strict_types=1);

namespace Tests\Unit\Invoices\Application\MarkInvoiceAsSentToClient;

use Modules\Invoices\Application\MarkInvoiceAsSentToClient\MarkInvoiceAsSentToClient;
use Modules\Invoices\Application\MarkInvoiceAsSentToClient\MarkInvoiceAsSentToClientHandler;
use Modules\Invoices\Domain\Exception\ConcurrentInvoiceModification;
use Modules\Invoices\Domain\Invoice;
use Modules\Invoices\Domain\InvoiceStatus;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Psr\Log\LogLevel;
use Symfony\Component\Clock\MockClock;
use Tests\Unit\Invoices\Fake\InMemoryInvoiceRepository;
use Tests\Unit\Invoices\Fake\InMemoryNotificationOutbox;
use Tests\Unit\Invoices\Fake\OutboxEntry;
use Tests\Unit\Invoices\Fake\SpyLogger;
use Tests\Unit\Invoices\Fixture\InvoiceMother;

#[CoversClass(MarkInvoiceAsSentToClientHandler::class)]
#[CoversClass(MarkInvoiceAsSentToClient::class)]
final class MarkInvoiceAsSentToClientHandlerTest extends TestCase
{
    private InMemoryNotificationOutbox $outbox;

    private InMemoryInvoiceRepository $invoices;

    private MockClock $clock;

    private SpyLogger $logger;

    #[\Override]
    protected function setUp(): void
    {
        $this->outbox = new InMemoryNotificationOutbox();
        $this->invoices = new InMemoryInvoiceRepository($this->outbox);
        $this->clock = new MockClock('2026-12-18 10:00:00', 'UTC');
        $this->logger = new SpyLogger();
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function unknownReferences(): iterable
    {
        yield 'uuid of another module' => ['0193e4a0-7b1c-7c3d-9e8f-123456789abc'];
        yield 'not a uuid' => ['notification-42'];
        yield 'empty string' => [''];
    }

    #[Test]
    public function itMarksAnInvoiceInSendingAsSentToClient(): void
    {
        $invoice = $this->storedInvoice(InvoiceStatus::Sending);
        $notificationId = $this->outbox->add($invoice->id, $this->clock->now());

        $this->handler()->handle(new MarkInvoiceAsSentToClient($notificationId));

        $stored = $this->invoices->get($invoice->id);

        $this->assertSame(InvoiceStatus::SentToClient, $stored->status);
        $this->assertEquals($this->clock->now(), $stored->updatedAt);
        $this->assertSame(1, $this->invoices->saves);
        $this->assertSame(OutboxEntry::DISPATCHED, $this->outbox->entry($notificationId)->status);
        $this->assertEquals($this->clock->now(), $this->outbox->entry($notificationId)->dispatchedAt);
        $this->assertSame([], $this->logger->records);
    }

    #[Test]
    public function aRepeatedWebhookForAnInvoiceAlreadySentToClientIsANoOp(): void
    {
        $invoice = $this->storedInvoice(InvoiceStatus::Sending);
        $notificationId = $this->outbox->add($invoice->id, $this->clock->now());
        $handler = $this->handler();

        $handler->handle(new MarkInvoiceAsSentToClient($notificationId));
        $updatedAt = $this->invoices->get($invoice->id)->updatedAt;
        $this->clock->sleep(60);
        $handler->handle(new MarkInvoiceAsSentToClient($notificationId));

        $stored = $this->invoices->get($invoice->id);

        $this->assertSame(InvoiceStatus::SentToClient, $stored->status);
        $this->assertEquals($updatedAt, $stored->updatedAt);
        $this->assertSame(1, $this->invoices->saves);
    }

    #[Test]
    public function anInvoiceStoredAsSentToClientIsNotSavedAgain(): void
    {
        $invoice = $this->storedInvoice(InvoiceStatus::SentToClient);
        $notificationId = $this->outbox->add($invoice->id, $this->clock->now());

        $this->handler()->handle(new MarkInvoiceAsSentToClient($notificationId));

        $this->assertSame(InvoiceStatus::SentToClient, $this->invoices->get($invoice->id)->status);
        $this->assertSame(0, $this->invoices->saves);
        $this->assertSame(OutboxEntry::DISPATCHED, $this->outbox->entry($notificationId)->status);
    }

    #[Test]
    #[DataProvider('unknownReferences')]
    public function anUnknownReferenceIsIgnored(string $reference): void
    {
        $invoice = $this->storedInvoice(InvoiceStatus::Sending);
        $notificationId = $this->outbox->add($invoice->id, $this->clock->now());

        $this->handler()->handle(new MarkInvoiceAsSentToClient($reference));

        $this->assertSame(InvoiceStatus::Sending, $this->invoices->get($invoice->id)->status);
        $this->assertSame(0, $this->invoices->saves);
        $this->assertSame(OutboxEntry::PENDING, $this->outbox->entry($notificationId)->status);
        $this->assertSame([], $this->logger->records);
    }

    #[Test]
    public function aReferenceToADeletedInvoiceIsIgnoredButMarkedDispatched(): void
    {
        $notificationId = $this->outbox->add(InvoiceMother::newId(), $this->clock->now());

        $this->handler()->handle(new MarkInvoiceAsSentToClient($notificationId));

        $this->assertSame(0, $this->invoices->saves);
        $this->assertSame(OutboxEntry::DISPATCHED, $this->outbox->entry($notificationId)->status);
    }

    #[Test]
    public function aDeliveryReportForADraftIsLoggedAndIgnored(): void
    {
        $invoice = $this->storedInvoice(InvoiceStatus::Draft);
        $notificationId = $this->outbox->add($invoice->id, $this->clock->now());

        $this->handler()->handle(new MarkInvoiceAsSentToClient($notificationId));

        $this->assertSame(InvoiceStatus::Draft, $this->invoices->get($invoice->id)->status);
        $this->assertSame(0, $this->invoices->saves);
        $this->assertSame(OutboxEntry::DISPATCHED, $this->outbox->entry($notificationId)->status);

        $warnings = $this->logger->recordsWithLevel(LogLevel::WARNING);

        $this->assertCount(1, $warnings);
        $this->assertSame('Delivery reported for an invoice in draft status; ignored.', $warnings[0]['message']);
        $this->assertSame(['invoice_id' => $invoice->id->toString(), 'notification_id' => $notificationId], $warnings[0]['context']);
    }

    #[Test]
    public function aConcurrentConfirmationIsRetriedAndEndsAsANoOp(): void
    {
        $invoice = $this->storedInvoice(InvoiceStatus::Sending);
        $notificationId = $this->outbox->add($invoice->id, $this->clock->now());
        $this->invoices->beforeNextSave(function(Invoice $saved): void {
            $parallel = $this->invoices->get($saved->id);
            $parallel->markAsSentToClient($this->clock->now());
            $this->invoices->save($parallel);
        });

        $this->handler()->handle(new MarkInvoiceAsSentToClient($notificationId));

        $this->assertSame(InvoiceStatus::SentToClient, $this->invoices->get($invoice->id)->status);
        $this->assertSame(1, $this->invoices->saves);
        $this->assertSame(2, $this->invoices->get($invoice->id)->version);
    }

    #[Test]
    public function aConcurrentUnrelatedChangeIsRetriedFromAFreshCopy(): void
    {
        $invoice = $this->storedInvoice(InvoiceStatus::Sending);
        $notificationId = $this->outbox->add($invoice->id, $this->clock->now());
        $this->invoices->beforeNextSave(fn(Invoice $saved) => $this->invoices->touch($saved->id));

        $this->handler()->handle(new MarkInvoiceAsSentToClient($notificationId));

        $stored = $this->invoices->get($invoice->id);

        $this->assertSame(InvoiceStatus::SentToClient, $stored->status);
        $this->assertSame(3, $stored->version);
        $this->assertSame(1, $this->invoices->saves);
    }

    #[Test]
    public function itGivesUpAfterTwoConflictingAttempts(): void
    {
        $invoice = $this->storedInvoice(InvoiceStatus::Sending);
        $notificationId = $this->outbox->add($invoice->id, $this->clock->now());
        $this->invoices->beforeNextSave(fn(Invoice $saved) => $this->invoices->touch($saved->id));
        $this->invoices->beforeNextSave(fn(Invoice $saved) => $this->invoices->touch($saved->id));

        try {
            $this->handler()->handle(new MarkInvoiceAsSentToClient($notificationId));
            $this->fail('Expected ConcurrentInvoiceModification.');
        } catch (ConcurrentInvoiceModification $exception) {
            $this->assertStringContainsString('expected version 2', $exception->getMessage());
        }

        $this->assertSame(InvoiceStatus::Sending, $this->invoices->get($invoice->id)->status);
        $this->assertSame(0, $this->invoices->saves);
    }

    private function handler(): MarkInvoiceAsSentToClientHandler
    {
        return new MarkInvoiceAsSentToClientHandler($this->outbox, $this->invoices, $this->clock, $this->logger);
    }

    private function storedInvoice(InvoiceStatus $status): Invoice
    {
        $invoice = InvoiceMother::withStatus($status);
        $this->invoices->add($invoice);

        return $invoice;
    }
}
