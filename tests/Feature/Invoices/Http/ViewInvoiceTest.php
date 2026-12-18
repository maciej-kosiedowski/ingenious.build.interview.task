<?php

declare(strict_types=1);

namespace Tests\Feature\Invoices\Http;

use Modules\Invoices\Presentation\Http\Controllers\ViewInvoiceController;
use Modules\Invoices\Presentation\Http\InvoiceExceptionRenderer;
use Modules\Invoices\Presentation\Http\Responses\InvoicePdfResponse;
use Modules\Invoices\Presentation\Http\Responses\InvoiceResponse;
use Modules\Shared\Presentation\Http\ProblemDetails;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use Tests\Feature\Invoices\Support\InvoiceApi;
use Tests\TestCase;

#[CoversClass(ViewInvoiceController::class)]
#[CoversClass(InvoiceResponse::class)]
#[CoversClass(InvoicePdfResponse::class)]
#[CoversClass(InvoiceExceptionRenderer::class)]
final class ViewInvoiceTest extends TestCase
{
    use InvoiceApi;

    /**
     * @return iterable<string, array{string}>
     */
    public static function jsonAcceptHeaders(): iterable
    {
        yield 'application/json' => ['application/json'];
        yield 'any media type' => ['*/*'];
        yield 'json preferred over pdf' => ['application/json, application/pdf;q=0.5'];
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function pdfAcceptHeaders(): iterable
    {
        yield 'application/pdf' => ['application/pdf'];
        yield 'pdf preferred over json' => ['application/pdf, application/json;q=0.5'];
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function malformedIds(): iterable
    {
        yield 'plain text' => ['not-a-uuid'];
        yield 'number' => ['12345'];
        yield 'uuid without dashes' => ['0193e5a47b1c7c8e9a2b3c4d5e6f7a8b'];
        yield 'uuid with extra character' => ['0193e5a4-7b1c-7c8e-9a2b-3c4d5e6f7a8bc'];
    }

    #[Test]
    public function itReturnsTheInvoiceAsJson(): void
    {
        $id = $this->createInvoice(['customer_id' => '0193e5a4-7b1c-7c8e-9a2b-3c4d5e6f7a8b']);

        $this->viewInvoice($id)
            ->assertOk()
            ->assertHeader('Vary', 'Accept')
            ->assertHeader('Content-Type', 'application/json')
            ->assertJsonPath('data.id', $id)
            ->assertJsonPath('data.status', 'draft')
            ->assertJsonPath('data.customer', [
                'id' => '0193e5a4-7b1c-7c8e-9a2b-3c4d5e6f7a8b',
                'name' => 'Acme Corporation',
                'email' => 'billing@acme.test',
            ])
            ->assertJsonPath('data.total_price', ['amount' => '4498', 'currency' => 'USD', 'formatted' => '$44.98'])
            ->assertJsonPath('data.links', [
                'self' => route('invoices.view', ['invoice' => $id]),
                'send' => route('invoices.send', ['invoice' => $id]),
            ])
            ->assertJsonStructure([
                'data' => [
                    'id',
                    'status',
                    'customer' => ['id', 'name', 'email'],
                    'currency',
                    'product_lines' => [
                        '*' => [
                            'position',
                            'product_name',
                            'quantity',
                            'unit_price' => ['amount', 'currency', 'formatted'],
                            'total_unit_price' => ['amount', 'currency', 'formatted'],
                        ],
                    ],
                    'total_price' => ['amount', 'currency', 'formatted'],
                    'created_at',
                    'updated_at',
                    'links' => ['self'],
                ],
            ]);
    }

    #[Test]
    public function itAcceptsAnUppercaseId(): void
    {
        $id = $this->createInvoice();

        $this->viewInvoice(strtoupper($id))
            ->assertOk()
            ->assertJsonPath('data.id', $id);
    }

    #[Test]
    #[DataProvider('jsonAcceptHeaders')]
    public function itNegotiatesJson(string $accept): void
    {
        $id = $this->createInvoice();

        $this->get(route('invoices.view', ['invoice' => $id]), ['Accept' => $accept])
            ->assertOk()
            ->assertHeader('Content-Type', 'application/json')
            ->assertHeader('Vary', 'Accept')
            ->assertJsonPath('data.id', $id);
    }

    #[Test]
    #[DataProvider('pdfAcceptHeaders')]
    public function itRendersThePdf(string $accept): void
    {
        $id = $this->createInvoice();

        $response = $this->get(route('invoices.view', ['invoice' => $id]), ['Accept' => $accept]);

        $response
            ->assertOk()
            ->assertHeader('Content-Type', 'application/pdf')
            ->assertHeader('Content-Disposition', sprintf('inline; filename=invoice-%s.pdf', $id))
            ->assertHeader('X-Content-Type-Options', 'nosniff')
            ->assertHeader('Vary', 'Accept');

        $content = $response->getContent();
        $this->assertIsString($content);
        $this->assertStringStartsWith('%PDF', $content);
        $this->assertSame((string) strlen($content), $response->headers->get('Content-Length'));

        $cacheControl = $response->headers->get('Cache-Control');
        $this->assertIsString($cacheControl);
        $this->assertStringContainsString('no-store', $cacheControl);
        $this->assertStringContainsString('private', $cacheControl);
    }

    #[Test]
    public function itRendersThePdfOfAnInvoiceWithoutLinesAndWithLargeAmountsAndMarkup(): void
    {
        $empty = $this->createInvoice(['product_lines' => []]);
        $large = $this->createInvoice([
            'customer_name' => 'Zoë Ñuñez-O’Brien & Co.',
            'product_lines' => [
                ['product_name' => 'Café crème €', 'quantity' => PHP_INT_MAX, 'unit_price' => PHP_INT_MAX],
                ['product_name' => 'Tom & Jerry "DVD" \'box\' 100% (1/2)', 'quantity' => 1, 'unit_price' => 1],
            ],
        ]);

        foreach ([$empty, $large] as $id) {
            $content = $this->get(route('invoices.view', ['invoice' => $id]), ['Accept' => 'application/pdf'])
                ->assertOk()
                ->getContent();

            $this->assertIsString($content);
            $this->assertStringStartsWith('%PDF', $content);
        }
    }

    #[Test]
    public function itReturnsProblemDetailsForAnUnknownInvoice(): void
    {
        $id = '0193e5a4-7b1c-7c8e-9a2b-3c4d5e6f7a8b';

        $this->viewInvoice($id)
            ->assertNotFound()
            ->assertHeader('Content-Type', ProblemDetails::MEDIA_TYPE)
            ->assertExactJson([
                'type' => 'https://invoices.example/problems/invoice-not-found',
                'title' => 'Not Found',
                'status' => 404,
                'detail' => sprintf('Invoice %s does not exist.', $id),
            ]);
    }

    #[Test]
    public function itReturnsProblemDetailsForAnUnknownInvoiceWhenAPdfIsRequested(): void
    {
        $this->get(route('invoices.view', ['invoice' => '0193e5a4-7b1c-7c8e-9a2b-3c4d5e6f7a8b']), ['Accept' => 'application/pdf'])
            ->assertNotFound()
            ->assertHeader('Content-Type', ProblemDetails::MEDIA_TYPE)
            ->assertJsonPath('type', 'https://invoices.example/problems/invoice-not-found');
    }

    #[Test]
    #[DataProvider('malformedIds')]
    public function itDoesNotRouteMalformedIds(string $id): void
    {
        $this->getJson('/api/invoices/' . $id)
            ->assertNotFound()
            ->assertHeader('Content-Type', ProblemDetails::MEDIA_TYPE)
            ->assertJsonPath('status', 404)
            ->assertJsonPath('title', 'Not Found');
    }
}
