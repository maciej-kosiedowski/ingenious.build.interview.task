<?php

declare(strict_types=1);

namespace Tests\Feature\Invoices\Notification;

use Modules\Invoices\Application\Notification\InvoiceNotifier;
use Modules\Invoices\Application\Notification\RelayInvoiceNotifications;
use Modules\Invoices\Infrastructure\Console\RelayInvoiceNotificationsCommand;
use Modules\Invoices\Infrastructure\Console\RetryFailedInvoiceNotificationsCommand;
use Modules\Invoices\Infrastructure\Persistence\DatabaseNotificationOutbox;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use Psr\Clock\ClockInterface;
use Symfony\Component\Clock\MockClock;
use Tests\Feature\Invoices\Support\FakeInvoiceNotifier;
use Tests\Feature\Invoices\Support\InvoiceApi;
use Tests\TestCase;

#[CoversClass(RelayInvoiceNotifications::class)]
#[CoversClass(RelayInvoiceNotificationsCommand::class)]
#[CoversClass(RetryFailedInvoiceNotificationsCommand::class)]
#[CoversClass(DatabaseNotificationOutbox::class)]
final class NotificationRelayFailureTest extends TestCase
{
    use InvoiceApi;

    private MockClock $clock;

    private FakeInvoiceNotifier $notifier;

    protected function setUp(): void
    {
        parent::setUp();

        $this->clock = new MockClock('2026-12-18 09:00:00', 'UTC');
        $this->notifier = FakeInvoiceNotifier::failingWith(new \RuntimeException('SMTP server unavailable'));
        $this->instance(ClockInterface::class, $this->clock);
        $this->instance(InvoiceNotifier::class, $this->notifier);
    }

    #[Test]
    public function itSchedulesARetryWithExponentialBackoff(): void
    {
        $id = $this->createInvoice();

        $this->sendInvoice($id)->assertAccepted()->assertJsonPath('data.status', 'sending');

        $this->assertSame(1, $this->notifier->calls);
        $entry = $this->outboxEntry($id);
        $this->assertSame('pending', $entry['status']);
        $this->assertSame(1, $entry['attempts']);
        $this->assertSame('2026-12-18 09:01:00.000000', $entry['available_at']);
        $this->assertNull($entry['reserved_until']);
        $this->assertSame('RuntimeException: SMTP server unavailable', $entry['last_error']);
        $this->assertSame('sending', $this->invoiceStatus($id));

        $this->runCommand('invoices:notifications:relay')
            ->expectsOutput('Dispatched: 0, retry scheduled: 0, failed: 0.')
            ->assertSuccessful();
        $this->assertSame(1, $this->notifier->calls);

        $this->clock->sleep(60);
        $this->runCommand('invoices:notifications:relay')
            ->expectsOutput('Dispatched: 0, retry scheduled: 1, failed: 0.')
            ->assertSuccessful();

        $entry = $this->outboxEntry($id);
        $this->assertSame(2, $entry['attempts']);
        $this->assertSame('pending', $entry['status']);
        $this->assertSame('2026-12-18 09:03:00.000000', $entry['available_at']);
    }

    #[Test]
    public function itMarksTheNotificationFailedAfterTheMaximumNumberOfAttempts(): void
    {
        $id = $this->createInvoice();
        $this->sendInvoice($id)->assertAccepted();

        for ($attempt = 2; $attempt < RelayInvoiceNotifications::MAX_ATTEMPTS; $attempt++) {
            $this->clock->sleep(3600);
            $this->runCommand('invoices:notifications:relay')
                ->expectsOutput('Dispatched: 0, retry scheduled: 1, failed: 0.')
                ->assertSuccessful();

            $this->assertSame($attempt, $this->outboxEntry($id)['attempts']);
            $this->assertSame('pending', $this->outboxEntry($id)['status']);
        }

        $this->clock->sleep(3600);
        $this->runCommand('invoices:notifications:relay')
            ->expectsOutput('Dispatched: 0, retry scheduled: 0, failed: 1.')
            ->assertSuccessful();

        $entry = $this->outboxEntry($id);
        $this->assertSame('failed', $entry['status']);
        $this->assertSame(RelayInvoiceNotifications::MAX_ATTEMPTS, $entry['attempts']);
        $this->assertSame('2026-12-18 13:00:00.000000', $entry['failed_at']);
        $this->assertNull($entry['reserved_until']);
        $this->assertSame('RuntimeException: SMTP server unavailable', $entry['last_error']);
        $this->assertSame(RelayInvoiceNotifications::MAX_ATTEMPTS, $this->notifier->calls);
        $this->assertSame('sending', $this->invoiceStatus($id));

        $this->clock->sleep(86400);
        $this->runCommand('invoices:notifications:relay')
            ->expectsOutput('Dispatched: 0, retry scheduled: 0, failed: 0.')
            ->assertSuccessful();
        $this->assertSame(RelayInvoiceNotifications::MAX_ATTEMPTS, $this->notifier->calls);
    }

    #[Test]
    public function itRequeuesFailedNotificationsAndDeliversThemOnceTheProviderRecovers(): void
    {
        $id = $this->createInvoice();
        $this->sendInvoice($id)->assertAccepted();
        $this->exhaustAttempts();
        $this->assertSame('failed', $this->outboxEntry($id)['status']);

        $this->clock->sleep(10);
        $this->runCommand('invoices:notifications:retry-failed')
            ->expectsOutput('Requeued 1 failed notification(s).')
            ->assertSuccessful();

        $entry = $this->outboxEntry($id);
        $this->assertSame('pending', $entry['status']);
        $this->assertSame(0, $entry['attempts']);
        $this->assertNull($entry['failed_at']);
        $this->assertSame('2026-12-18 13:00:10.000000', $entry['available_at']);

        $this->runCommand('invoices:notifications:retry-failed')
            ->expectsOutput('Requeued 0 failed notification(s).')
            ->assertSuccessful();

        $this->notifier->recover();
        $this->runCommand('invoices:notifications:relay')
            ->expectsOutput('Dispatched: 1, retry scheduled: 0, failed: 0.')
            ->assertSuccessful();

        $notificationId = $this->outboxEntryId($id);
        $this->assertSame('dispatched', $this->outboxEntry($id)['status']);
        $this->assertCount(1, $this->notifier->sent);
        $this->assertSame($notificationId, $this->notifier->sent[0]->notificationId);

        $this->deliverWebhook($notificationId)->assertNoContent();

        $this->viewInvoice($id)
            ->assertJsonPath('data.status', 'sent-to-client')
            ->assertJsonMissingPath('data.links.send');
    }

    #[Test]
    public function itRecoversOnTheNextRetryWithoutReachingTheLimit(): void
    {
        $id = $this->createInvoice();
        $this->sendInvoice($id)->assertAccepted();
        $this->assertSame('pending', $this->outboxEntry($id)['status']);

        $this->notifier->recover();
        $this->clock->sleep(60);
        $this->runCommand('invoices:notifications:relay')
            ->expectsOutput('Dispatched: 1, retry scheduled: 0, failed: 0.')
            ->assertSuccessful();

        $entry = $this->outboxEntry($id);
        $this->assertSame('dispatched', $entry['status']);
        $this->assertSame(2, $entry['attempts']);
        $this->assertSame('2026-12-18 09:01:00.000000', $entry['dispatched_at']);
    }

    #[Test]
    public function aFailingNotifierDoesNotFailTheSendRequest(): void
    {
        $id = $this->createInvoice();

        $this->sendInvoice($id)
            ->assertAccepted()
            ->assertJsonPath('data.status', 'sending');

        $this->sendInvoice($id)->assertConflict();
    }

    private function exhaustAttempts(): void
    {
        for ($attempt = 2; $attempt <= RelayInvoiceNotifications::MAX_ATTEMPTS; $attempt++) {
            $this->clock->sleep(3600);
            $this->runCommand('invoices:notifications:relay')->assertSuccessful();
        }
    }
}
