<?php

declare(strict_types=1);

namespace Tests\Feature\Invoices\Notification;

use Illuminate\Support\Facades\Bus;
use Modules\Invoices\Application\MarkInvoiceAsSentToClient\MarkInvoiceAsSentToClientHandler;
use Modules\Invoices\Application\Notification\InvoiceNotifier;
use Modules\Invoices\Application\Notification\RelayInvoiceNotifications;
use Modules\Invoices\Infrastructure\Console\RelayInvoiceNotificationsCommand;
use Modules\Invoices\Infrastructure\Notification\NotificationsModuleInvoiceNotifier;
use Modules\Invoices\Infrastructure\Notification\RelayInvoiceNotificationsJob;
use Modules\Invoices\Infrastructure\Notification\WebhookDeliveredListener;
use Modules\Notifications\Application\Facades\NotificationFacade;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use Psr\Clock\ClockInterface;
use Symfony\Component\Clock\MockClock;
use Tests\Feature\Invoices\Support\FakeInvoiceNotifier;
use Tests\Feature\Invoices\Support\InvoiceApi;
use Tests\Feature\Invoices\Support\RecordingDriver;
use Tests\TestCase;

#[CoversClass(RelayInvoiceNotifications::class)]
#[CoversClass(RelayInvoiceNotificationsJob::class)]
#[CoversClass(RelayInvoiceNotificationsCommand::class)]
#[CoversClass(WebhookDeliveredListener::class)]
#[CoversClass(NotificationsModuleInvoiceNotifier::class)]
#[CoversClass(MarkInvoiceAsSentToClientHandler::class)]
final class InvoiceDeliveryFlowTest extends TestCase
{
    use InvoiceApi;

    private MockClock $clock;

    protected function setUp(): void
    {
        parent::setUp();

        $this->clock = new MockClock('2026-12-18 09:00:00', 'UTC');
        $this->instance(ClockInterface::class, $this->clock);
    }

    #[Test]
    public function itDeliversTheInvoiceThroughTheQueuedRelayAndTheWebhook(): void
    {
        $driver = $this->recordingDriver();
        $id = $this->createInvoice();

        $this->sendInvoice($id)->assertAccepted()->assertJsonPath('data.status', 'sending');

        $entry = $this->outboxEntry($id);
        $this->assertSame('dispatched', $entry['status']);
        $this->assertSame(1, $entry['attempts']);
        $this->assertSame('2026-12-18 09:00:00.000000', $entry['dispatched_at']);
        $this->assertNull($entry['reserved_until']);

        $notificationId = $this->outboxEntryId($id);
        $this->assertSame([
            [
                'toEmail' => 'billing@acme.test',
                'subject' => sprintf('Invoice %s', $id),
                'message' => sprintf("Hello Acme Corporation,\n\nyour invoice %s for %s is ready.\n", $id, '$44.98'),
                'reference' => $notificationId,
            ],
        ], $driver->sent);

        $this->assertSame('sending', $this->invoiceStatus($id));

        $this->clock->sleep(30);
        $this->deliverWebhook($notificationId)->assertNoContent();

        $this->viewInvoice($id)
            ->assertOk()
            ->assertJsonPath('data.status', 'sent-to-client')
            ->assertJsonPath('data.updated_at', '2026-12-18T09:00:30.000+00:00')
            ->assertJsonPath('data.links', ['self' => route('invoices.view', ['invoice' => $id])])
            ->assertJsonMissingPath('data.links.send');
    }

    #[Test]
    public function itDeliversTheInvoiceThroughTheRelayCommand(): void
    {
        Bus::fake([RelayInvoiceNotificationsJob::class]);
        $notifier = FakeInvoiceNotifier::working();
        $this->instance(InvoiceNotifier::class, $notifier);

        $id = $this->createInvoice();
        $this->sendInvoice($id)->assertAccepted();

        Bus::assertDispatched(RelayInvoiceNotificationsJob::class);
        $this->assertSame('pending', $this->outboxEntry($id)['status']);
        $this->assertSame([], $notifier->sent);

        $this->runCommand('invoices:notifications:relay')
            ->expectsOutput('Dispatched: 1, retry scheduled: 0, failed: 0.')
            ->assertSuccessful();

        $notificationId = $this->outboxEntryId($id);
        $this->assertSame('dispatched', $this->outboxEntry($id)['status']);
        $this->assertCount(1, $notifier->sent);
        $this->assertSame($notificationId, $notifier->sent[0]->notificationId);
        $this->assertSame('billing@acme.test', $notifier->sent[0]->toEmail);

        $this->runCommand('invoices:notifications:relay')
            ->expectsOutput('Dispatched: 0, retry scheduled: 0, failed: 0.')
            ->assertSuccessful();
        $this->assertCount(1, $notifier->sent);

        $this->deliverWebhook($notificationId)->assertNoContent();

        $this->viewInvoice($id)
            ->assertJsonPath('data.status', 'sent-to-client')
            ->assertJsonMissingPath('data.links.send');
    }

    #[Test]
    public function itRespectsTheRelayLimit(): void
    {
        Bus::fake([RelayInvoiceNotificationsJob::class]);
        $notifier = FakeInvoiceNotifier::working();
        $this->instance(InvoiceNotifier::class, $notifier);

        $first = $this->createInvoice();
        $second = $this->createInvoice();
        $this->sendInvoice($first)->assertAccepted();
        $this->clock->sleep(1);
        $this->sendInvoice($second)->assertAccepted();

        $this->runCommand('invoices:notifications:relay', ['--limit' => 1])
            ->expectsOutput('Dispatched: 1, retry scheduled: 0, failed: 0.')
            ->assertSuccessful();

        $this->assertSame('dispatched', $this->outboxEntry($first)['status']);
        $this->assertSame('pending', $this->outboxEntry($second)['status']);
    }

    #[Test]
    public function itRejectsAnInvalidRelayLimit(): void
    {
        $this->runCommand('invoices:notifications:relay', ['--limit' => '0'])
            ->expectsOutput('The --limit option must be a positive integer.')
            ->assertExitCode(2);

        $this->runCommand('invoices:notifications:relay', ['--limit' => 'abc'])
            ->assertExitCode(2);
    }

    #[Test]
    public function itTreatsADuplicateWebhookAsIdempotent(): void
    {
        $id = $this->createInvoice();
        $this->sendInvoice($id)->assertAccepted();
        $notificationId = $this->outboxEntryId($id);

        $this->deliverWebhook($notificationId)->assertNoContent();
        $first = $this->viewInvoice($id)->assertJsonPath('data.status', 'sent-to-client')->json('data');

        $this->clock->sleep(60);
        $this->deliverWebhook($notificationId)->assertNoContent();
        $this->deliverWebhook(strtoupper($notificationId))->assertNoContent();

        $this->assertSame($first, $this->viewInvoice($id)->json('data'));
        $this->assertDatabaseHas('invoices', ['id' => $id, 'status' => 'sent-to-client', 'version' => 3]);
    }

    #[Test]
    public function itIgnoresAWebhookWithAnUnknownReference(): void
    {
        $id = $this->createInvoice();
        $this->sendInvoice($id)->assertAccepted();
        $before = $this->viewInvoice($id)->json('data');

        $this->deliverWebhook('0193e5a4-7b1c-7c8e-9a2b-3c4d5e6f7a8b')->assertNoContent();

        $this->assertSame($before, $this->viewInvoice($id)->json('data'));
        $this->assertSame('sending', $this->invoiceStatus($id));
    }

    #[Test]
    public function itIgnoresAWebhookThatReferencesTheInvoiceIdInsteadOfTheNotificationId(): void
    {
        $id = $this->createInvoice();
        $this->sendInvoice($id)->assertAccepted();

        $this->deliverWebhook($id)->assertNoContent();

        $this->assertSame('sending', $this->invoiceStatus($id));
    }

    #[Test]
    public function itLeavesADraftUntouchedWhenNoNotificationExists(): void
    {
        $id = $this->createInvoice();

        $this->deliverWebhook($id)->assertNoContent();

        $this->assertSame('draft', $this->invoiceStatus($id));
    }

    #[Test]
    public function itConfirmsDeliveryReportedBeforeTheRelayFinished(): void
    {
        Bus::fake([RelayInvoiceNotificationsJob::class]);
        $notifier = FakeInvoiceNotifier::working();
        $this->instance(InvoiceNotifier::class, $notifier);

        $id = $this->createInvoice();
        $this->sendInvoice($id)->assertAccepted();
        $notificationId = $this->outboxEntryId($id);

        $this->deliverWebhook($notificationId)->assertNoContent();

        $this->assertSame('sent-to-client', $this->invoiceStatus($id));
        $this->assertSame('dispatched', $this->outboxEntry($id)['status']);

        $this->runCommand('invoices:notifications:relay')
            ->expectsOutput('Dispatched: 0, retry scheduled: 0, failed: 0.')
            ->assertSuccessful();
        $this->assertSame([], $notifier->sent);
    }

    private function recordingDriver(): RecordingDriver
    {
        $driver = new RecordingDriver();
        $this->instance(InvoiceNotifier::class, new NotificationsModuleInvoiceNotifier(new NotificationFacade($driver)));

        return $driver;
    }
}
