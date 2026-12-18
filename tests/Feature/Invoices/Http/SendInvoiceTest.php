<?php

declare(strict_types=1);

namespace Tests\Feature\Invoices\Http;

use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\DB;
use Modules\Invoices\Infrastructure\Notification\RelayInvoiceNotificationsJob;
use Modules\Invoices\Infrastructure\Persistence\DatabaseInvoiceRepository;
use Modules\Invoices\Infrastructure\Persistence\DatabaseNotificationOutbox;
use Modules\Invoices\Presentation\Http\Controllers\SendInvoiceController;
use Modules\Invoices\Presentation\Http\InvoiceExceptionRenderer;
use Modules\Invoices\Presentation\Http\Responses\InvoiceSendAcceptedResponse;
use Modules\Shared\Presentation\Http\ProblemDetails;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use Tests\Feature\Invoices\Support\InvoiceApi;
use Tests\TestCase;

#[CoversClass(SendInvoiceController::class)]
#[CoversClass(InvoiceSendAcceptedResponse::class)]
#[CoversClass(InvoiceExceptionRenderer::class)]
final class SendInvoiceTest extends TestCase
{
    use InvoiceApi;

    #[Test]
    public function itAcceptsTheSendRequest(): void
    {
        $id = $this->createInvoice();

        $this->sendInvoice($id)
            ->assertAccepted()
            ->assertHeader('Location', route('invoices.view', ['invoice' => $id]))
            ->assertJsonPath('data.id', $id)
            ->assertJsonPath('data.status', 'sending')
            ->assertJsonPath('data.links', ['self' => route('invoices.view', ['invoice' => $id])]);

        $this->assertSame('sending', $this->invoiceStatus($id));
        $this->assertDatabaseHas(DatabaseInvoiceRepository::INVOICES, ['id' => $id, 'status' => 'sending', 'version' => 2]);
    }

    #[Test]
    public function itWritesOneOutboxEntryAndQueuesTheRelay(): void
    {
        Bus::fake([RelayInvoiceNotificationsJob::class]);

        $id = $this->createInvoice();

        $this->sendInvoice($id)->assertAccepted();

        Bus::assertDispatchedTimes(RelayInvoiceNotificationsJob::class, 1);

        $entry = $this->outboxEntry($id);
        $this->assertSame('pending', $entry['status']);
        $this->assertSame(0, $entry['attempts']);
        $this->assertNull($entry['reserved_until']);
        $this->assertNull($entry['dispatched_at']);
    }

    #[Test]
    public function itRejectsASecondSendWithAConflict(): void
    {
        $id = $this->createInvoice();
        $this->sendInvoice($id)->assertAccepted();

        $this->sendInvoice($id)
            ->assertConflict()
            ->assertHeader('Content-Type', ProblemDetails::MEDIA_TYPE)
            ->assertExactJson([
                'type' => 'https://invoices.example/problems/invalid-status-transition',
                'title' => 'Conflict',
                'status' => 409,
                'detail' => 'An invoice in "sending" status cannot move to "sending" status.',
                'current_status' => 'sending',
                'requested_status' => 'sending',
            ]);

        $this->assertSame(1, DB::table(DatabaseNotificationOutbox::TABLE)->where('invoice_id', $id)->count());
    }

    #[Test]
    public function itRejectsSendingADraftWithoutProductLines(): void
    {
        $id = $this->createInvoice(['product_lines' => []]);

        $this->sendInvoice($id)
            ->assertUnprocessable()
            ->assertHeader('Content-Type', ProblemDetails::MEDIA_TYPE)
            ->assertExactJson([
                'type' => 'https://invoices.example/problems/invoice-cannot-be-sent',
                'title' => 'Unprocessable Content',
                'status' => 422,
                'detail' => sprintf('Invoice %s has no product lines, so it cannot be sent.', $id),
            ]);

        $this->assertSame('draft', $this->invoiceStatus($id));
        $this->assertSame(0, DB::table(DatabaseNotificationOutbox::TABLE)->count());
    }

    #[Test]
    public function itReturnsNotFoundForAnUnknownInvoice(): void
    {
        $id = '0193e5a4-7b1c-7c8e-9a2b-3c4d5e6f7a8b';

        $this->sendInvoice($id)
            ->assertNotFound()
            ->assertHeader('Content-Type', ProblemDetails::MEDIA_TYPE)
            ->assertJsonPath('type', 'https://invoices.example/problems/invoice-not-found')
            ->assertJsonPath('detail', sprintf('Invoice %s does not exist.', $id));
    }

    #[Test]
    public function itDoesNotRouteAMalformedId(): void
    {
        $this->postJson('/api/invoices/not-a-uuid/send')
            ->assertNotFound()
            ->assertHeader('Content-Type', ProblemDetails::MEDIA_TYPE);
    }

    #[Test]
    public function itOnlyAcceptsPost(): void
    {
        $id = $this->createInvoice();

        $this->getJson(route('invoices.send', ['invoice' => $id]))
            ->assertMethodNotAllowed()
            ->assertHeader('Content-Type', ProblemDetails::MEDIA_TYPE)
            ->assertHeader('Allow', 'POST');

        $this->assertSame('draft', $this->invoiceStatus($id));
    }
}
