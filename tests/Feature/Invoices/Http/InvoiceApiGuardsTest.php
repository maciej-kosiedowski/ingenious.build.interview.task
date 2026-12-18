<?php

declare(strict_types=1);

namespace Tests\Feature\Invoices\Http;

use Modules\Invoices\Application\Security\AccessDenied;
use Modules\Invoices\Application\Security\Actor;
use Modules\Invoices\Application\Security\InvoiceAccessPolicy;
use Modules\Invoices\Application\Security\InvoiceAction;
use Modules\Invoices\Domain\Invoice;
use Modules\Invoices\Infrastructure\Persistence\DatabaseInvoiceRepository;
use Modules\Invoices\Infrastructure\Providers\InvoicesServiceProvider;
use Modules\Invoices\Presentation\Http\InvoiceExceptionRenderer;
use Modules\Shared\Presentation\Http\ProblemDetails;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use Tests\Feature\Invoices\Support\InvoiceApi;
use Tests\TestCase;

#[CoversClass(InvoiceExceptionRenderer::class)]
#[CoversClass(InvoicesServiceProvider::class)]
final class InvoiceApiGuardsTest extends TestCase
{
    use InvoiceApi;

    #[Test]
    public function itReturnsForbiddenWhenThePolicyDeniesCreating(): void
    {
        $this->denyAccess();

        $this->postInvoice(self::validPayload())
            ->assertForbidden()
            ->assertHeader('Content-Type', ProblemDetails::MEDIA_TYPE)
            ->assertJsonPath('type', 'https://invoices.example/problems/access-denied')
            ->assertJsonPath('detail', 'You are not allowed to create this invoice.');

        $this->assertDatabaseCount(DatabaseInvoiceRepository::INVOICES, 0);
    }

    #[Test]
    public function itReturnsForbiddenWhenThePolicyDeniesViewingOrSending(): void
    {
        $id = $this->createInvoice();
        $this->denyAccess();

        $this->viewInvoice($id)
            ->assertForbidden()
            ->assertJsonPath('type', 'https://invoices.example/problems/access-denied');
        $this->get(route('invoices.view', ['invoice' => $id]), ['Accept' => 'application/pdf'])
            ->assertForbidden();
        $this->sendInvoice($id)
            ->assertForbidden()
            ->assertJsonPath('detail', 'You are not allowed to send this invoice.');

        $this->assertDatabaseHas(DatabaseInvoiceRepository::INVOICES, ['id' => $id, 'status' => 'draft']);
    }

    #[Test]
    public function itLimitsTheNumberOfRequestsPerClient(): void
    {
        $uri = route('invoices.view', ['invoice' => '0193e5a4-7b1c-7c8e-9a2b-3c4d5e6f7a8b']);

        for ($request = 1; $request <= InvoicesServiceProvider::REQUESTS_PER_MINUTE; ++$request) {
            $this->getJson($uri)->assertNotFound();
        }

        $this->getJson($uri)
            ->assertTooManyRequests()
            ->assertHeader('Content-Type', ProblemDetails::MEDIA_TYPE)
            ->assertHeader('Retry-After')
            ->assertJsonPath('status', 429);
    }

    private function denyAccess(): void
    {
        $this->app->instance(InvoiceAccessPolicy::class, new class implements InvoiceAccessPolicy {
            #[\Override]
            public function authorize(Actor $actor, InvoiceAction $action, ?Invoice $invoice = null): void
            {
                throw AccessDenied::to($action);
            }
        });
    }
}
