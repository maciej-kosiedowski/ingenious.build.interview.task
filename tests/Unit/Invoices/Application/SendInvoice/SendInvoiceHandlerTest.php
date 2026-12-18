<?php

declare(strict_types=1);

namespace Tests\Unit\Invoices\Application\SendInvoice;

use Modules\Invoices\Application\Security\AccessDenied;
use Modules\Invoices\Application\Security\Actor;
use Modules\Invoices\Application\Security\InvoiceAction;
use Modules\Invoices\Application\SendInvoice\SendInvoice;
use Modules\Invoices\Application\SendInvoice\SendInvoiceHandler;
use Modules\Invoices\Domain\Exception\ConcurrentInvoiceModification;
use Modules\Invoices\Domain\Exception\InvalidInvoiceData;
use Modules\Invoices\Domain\Exception\InvalidInvoiceStatusTransition;
use Modules\Invoices\Domain\Exception\InvoiceCannotBeSent;
use Modules\Invoices\Domain\Exception\InvoiceNotFound;
use Modules\Invoices\Domain\Invoice;
use Modules\Invoices\Domain\InvoiceStatus;
use Modules\Invoices\Domain\ProductLine\ProductLines;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Clock\MockClock;
use Tests\Unit\Invoices\Fake\InMemoryInvoiceRepository;
use Tests\Unit\Invoices\Fake\InMemoryNotificationOutbox;
use Tests\Unit\Invoices\Fake\OutboxEntry;
use Tests\Unit\Invoices\Fake\RecordingInvoiceAccessPolicy;
use Tests\Unit\Invoices\Fake\SpyRelayTrigger;
use Tests\Unit\Invoices\Fixture\InvoiceMother;

#[CoversClass(SendInvoiceHandler::class)]
#[CoversClass(SendInvoice::class)]
final class SendInvoiceHandlerTest extends TestCase
{
    private InMemoryNotificationOutbox $outbox;

    private InMemoryInvoiceRepository $invoices;

    private SpyRelayTrigger $relayTrigger;

    private MockClock $clock;

    #[\Override]
    protected function setUp(): void
    {
        $this->outbox = new InMemoryNotificationOutbox();
        $this->invoices = new InMemoryInvoiceRepository($this->outbox);
        $this->relayTrigger = new SpyRelayTrigger();
        $this->clock = new MockClock('2026-12-18 10:00:00', 'UTC');
    }

    /**
     * @return iterable<string, array{InvoiceStatus}>
     */
    public static function nonDraftStatuses(): iterable
    {
        yield 'sending' => [InvoiceStatus::Sending];
        yield 'sent-to-client' => [InvoiceStatus::SentToClient];
    }

    #[Test]
    public function itMovesTheDraftToSendingQueuesTheNotificationAndRequestsARelay(): void
    {
        $invoice = InvoiceMother::draft();
        $this->invoices->add($invoice);
        $policy = RecordingInvoiceAccessPolicy::allowing();
        $actor = Actor::user('user-1');

        $this->handler($policy)->handle(new SendInvoice($actor, $invoice->id->toString()));

        $stored = $this->invoices->get($invoice->id);

        $this->assertSame(InvoiceStatus::Sending, $stored->status);
        $this->assertEquals($this->clock->now(), $stored->updatedAt);
        $this->assertSame(2, $stored->version);
        $this->assertSame(1, $this->relayTrigger->requests);

        $entries = $this->outbox->entries();

        $this->assertCount(1, $entries);
        $this->assertTrue($entries[0]->invoiceId->equals($invoice->id));
        $this->assertSame(OutboxEntry::PENDING, $entries[0]->status);
        $this->assertEquals($this->clock->now(), $entries[0]->availableAt);

        $this->assertCount(1, $policy->requests);
        $this->assertSame($actor, $policy->requests[0]['actor']);
        $this->assertSame(InvoiceAction::Send, $policy->requests[0]['action']);
        $this->assertInstanceOf(Invoice::class, $policy->requests[0]['invoice']);
        $this->assertTrue($invoice->id->equals($policy->requests[0]['invoice']->id));
    }

    #[Test]
    public function aDenyingPolicyLeavesTheInvoiceUntouched(): void
    {
        $invoice = InvoiceMother::draft();
        $this->invoices->add($invoice);

        try {
            $this->handler(RecordingInvoiceAccessPolicy::denying())->handle(new SendInvoice(Actor::anonymous(), $invoice->id->toString()));
            $this->fail('Expected AccessDenied.');
        } catch (AccessDenied $exception) {
            $this->assertSame('You are not allowed to send this invoice.', $exception->getMessage());
        }

        $this->assertNothingHappened($invoice, InvoiceStatus::Draft);
    }

    #[Test]
    public function aDraftWithoutProductLinesCannotBeSent(): void
    {
        $invoice = InvoiceMother::draft(ProductLines::empty(InvoiceMother::usd()));
        $this->invoices->add($invoice);

        try {
            $this->handler()->handle(new SendInvoice(Actor::anonymous(), $invoice->id->toString()));
            $this->fail('Expected InvoiceCannotBeSent.');
        } catch (InvoiceCannotBeSent $exception) {
            $this->assertStringContainsString('has no product lines', $exception->getMessage());
        }

        $this->assertNothingHappened($invoice, InvoiceStatus::Draft);
    }

    #[Test]
    #[DataProvider('nonDraftStatuses')]
    public function anInvoiceThatIsNotADraftCannotBeSentAgain(InvoiceStatus $status): void
    {
        $invoice = InvoiceMother::withStatus($status);
        $this->invoices->add($invoice);

        try {
            $this->handler()->handle(new SendInvoice(Actor::anonymous(), $invoice->id->toString()));
            $this->fail('Expected InvalidInvoiceStatusTransition.');
        } catch (InvalidInvoiceStatusTransition $exception) {
            $this->assertSame($status, $exception->from);
        }

        $this->assertNothingHappened($invoice, $status);
    }

    #[Test]
    public function aMissingInvoiceIsReportedAsNotFound(): void
    {
        $this->expectException(InvoiceNotFound::class);

        try {
            $this->handler()->handle(new SendInvoice(Actor::anonymous(), InvoiceMother::newId()->toString()));
        } finally {
            $this->assertSame(0, $this->relayTrigger->requests);
        }
    }

    #[Test]
    public function aMalformedIdentifierIsRejected(): void
    {
        $this->expectExceptionObject(InvalidInvoiceData::invoiceId('../etc/passwd'));

        $this->handler()->handle(new SendInvoice(Actor::anonymous(), '../etc/passwd'));
    }

    #[Test]
    public function aConcurrentModificationIsReportedAndNoRelayIsRequested(): void
    {
        $invoice = InvoiceMother::draft();
        $this->invoices->add($invoice);
        $this->invoices->beforeNextSave(fn(Invoice $saved) => $this->invoices->touch($saved->id));

        try {
            $this->handler()->handle(new SendInvoice(Actor::anonymous(), $invoice->id->toString()));
            $this->fail('Expected ConcurrentInvoiceModification.');
        } catch (ConcurrentInvoiceModification $exception) {
            $this->assertStringContainsString('expected version 1', $exception->getMessage());
        }

        $this->assertSame(InvoiceStatus::Draft, $this->invoices->get($invoice->id)->status);
        $this->assertSame([], $this->outbox->entries());
        $this->assertSame(0, $this->relayTrigger->requests);
    }

    private function handler(?RecordingInvoiceAccessPolicy $policy = null): SendInvoiceHandler
    {
        return new SendInvoiceHandler(
            $this->invoices,
            $policy ?? RecordingInvoiceAccessPolicy::allowing(),
            $this->relayTrigger,
            $this->clock,
        );
    }

    private function assertNothingHappened(Invoice $invoice, InvoiceStatus $status): void
    {
        $stored = $this->invoices->get($invoice->id);

        $this->assertSame($status, $stored->status);
        $this->assertEquals($invoice->updatedAt, $stored->updatedAt);
        $this->assertSame(0, $this->invoices->saves);
        $this->assertSame([], $this->outbox->entries());
        $this->assertSame(0, $this->relayTrigger->requests);
    }
}
