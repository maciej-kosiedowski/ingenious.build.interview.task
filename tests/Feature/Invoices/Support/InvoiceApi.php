<?php

declare(strict_types=1);

namespace Tests\Feature\Invoices\Support;

use Illuminate\Support\Facades\DB;
use Illuminate\Testing\PendingCommand;
use Illuminate\Testing\TestResponse;
use Modules\Invoices\Infrastructure\Persistence\DatabaseNotificationOutbox;
use Symfony\Component\HttpFoundation\Response;

trait InvoiceApi
{
    /**
     * @param array<string, mixed> $overrides
     *
     * @return array<string, mixed>
     */
    private static function validPayload(array $overrides = []): array
    {
        return [
            'customer_name' => 'Acme Corporation',
            'customer_email' => 'billing@acme.test',
            'product_lines' => [
                ['product_name' => 'Widget', 'quantity' => 2, 'unit_price' => 1999],
                ['product_name' => 'Gadget', 'quantity' => 1, 'unit_price' => 500],
            ],
            ...$overrides,
        ];
    }

    /**
     * @param array<string, mixed> $payload
     *
     * @return TestResponse<Response>
     */
    private function postInvoice(array $payload): TestResponse
    {
        return $this->postJson(route('invoices.create'), $payload);
    }

    /**
     * @param array<string, mixed> $overrides
     */
    private function createInvoice(array $overrides = []): string
    {
        $id = $this->postInvoice(self::validPayload($overrides))->assertCreated()->json('data.id');
        $this->assertIsString($id);

        return $id;
    }

    /**
     * @return TestResponse<Response>
     */
    private function viewInvoice(string $id): TestResponse
    {
        return $this->getJson(route('invoices.view', ['invoice' => $id]));
    }

    /**
     * @return TestResponse<Response>
     */
    private function sendInvoice(string $id): TestResponse
    {
        return $this->postJson(route('invoices.send', ['invoice' => $id]));
    }

    private function invoiceStatus(string $id): string
    {
        $status = $this->viewInvoice($id)->assertOk()->json('data.status');
        $this->assertIsString($status);

        return $status;
    }

    /**
     * @return TestResponse<Response>
     */
    private function deliverWebhook(string $reference): TestResponse
    {
        return $this->getJson(route('notification.hook', ['action' => 'delivered', 'reference' => $reference]));
    }

    /**
     * @return array<string, mixed>
     */
    private function outboxEntry(string $invoiceId): array
    {
        return get_object_vars(DB::table(DatabaseNotificationOutbox::TABLE)->where('invoice_id', $invoiceId)->sole());
    }

    private function outboxEntryId(string $invoiceId): string
    {
        $id = $this->outboxEntry($invoiceId)['id'];
        $this->assertIsString($id);

        return $id;
    }

    /**
     * @param array<string, mixed> $parameters
     */
    private function runCommand(string $command, array $parameters = []): PendingCommand
    {
        $pending = $this->artisan($command, $parameters);
        $this->assertInstanceOf(PendingCommand::class, $pending);

        return $pending;
    }
}
