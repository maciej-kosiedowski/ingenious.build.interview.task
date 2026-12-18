<?php

declare(strict_types=1);

namespace Tests\Feature\Invoices\Notification;

use Illuminate\Console\Scheduling\Event;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Contracts\Bus\Dispatcher;
use Modules\Invoices\Application\Notification\NotificationRelayTrigger;
use Modules\Invoices\Infrastructure\Notification\QueueNotificationRelayTrigger;
use Modules\Invoices\Infrastructure\Providers\InvoicesServiceProvider;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use Psr\Log\NullLogger;
use Tests\Feature\Invoices\Support\InvoiceApi;
use Tests\TestCase;

#[CoversClass(QueueNotificationRelayTrigger::class)]
#[CoversClass(InvoicesServiceProvider::class)]
final class NotificationRelayOperationsTest extends TestCase
{
    use InvoiceApi;

    #[Test]
    public function theSchedulerRunsTheRelayEveryMinuteWithoutOverlapping(): void
    {
        $relays = array_values(array_filter(
            $this->app->make(Schedule::class)->events(),
            static fn(Event $event): bool => str_contains((string) $event->command, 'invoices:notifications:relay'),
        ));

        $this->assertCount(1, $relays);
        $this->assertSame('* * * * *', $relays[0]->expression);
        $this->assertTrue($relays[0]->withoutOverlapping);
    }

    #[Test]
    public function sendingSucceedsWhenTheQueueIsDownAndTheScheduledRelayDeliversLater(): void
    {
        $bus = $this->createStub(Dispatcher::class);
        $bus->method('dispatch')->willThrowException(new \RuntimeException('Connection refused [tcp://redis:6379]'));
        $this->app->instance(NotificationRelayTrigger::class, new QueueNotificationRelayTrigger($bus, new NullLogger()));

        $id = $this->createInvoice();

        $this->sendInvoice($id)->assertAccepted()->assertJsonPath('data.status', 'sending');
        $this->assertSame('pending', $this->outboxEntry($id)['status']);

        $this->runCommand('invoices:notifications:relay')->assertSuccessful();

        $this->assertSame('dispatched', $this->outboxEntry($id)['status']);
        $this->assertSame('sending', $this->invoiceStatus($id));
    }
}
