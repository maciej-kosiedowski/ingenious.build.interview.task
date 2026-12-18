<?php

declare(strict_types=1);

namespace Tests\Feature\Invoices\Http;

use Illuminate\Support\Facades\DB;
use Modules\Invoices\Infrastructure\Persistence\DatabaseInvoiceRepository;
use Modules\Invoices\Infrastructure\Persistence\DatabaseNotificationOutbox;
use Modules\Invoices\Presentation\Http\Controllers\CreateInvoiceController;
use Modules\Invoices\Presentation\Http\Requests\CreateInvoiceRequest;
use Modules\Invoices\Presentation\Http\Resources\InvoiceResource;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use Psr\Clock\ClockInterface;
use Ramsey\Uuid\Rfc4122\FieldsInterface;
use Ramsey\Uuid\Uuid;
use Symfony\Component\Clock\MockClock;
use Tests\Feature\Invoices\Support\InvoiceApi;
use Tests\TestCase;

#[CoversClass(CreateInvoiceController::class)]
#[CoversClass(CreateInvoiceRequest::class)]
#[CoversClass(InvoiceResource::class)]
final class CreateInvoiceTest extends TestCase
{
    use InvoiceApi;

    private const string NOW = '2026-12-18 10:15:30.123456';

    protected function setUp(): void
    {
        parent::setUp();

        $this->instance(ClockInterface::class, new MockClock(self::NOW, 'UTC'));
    }

    /**
     * @return iterable<string, array{array<string, mixed>}>
     */
    public static function acceptedEdgeCasePayloads(): iterable
    {
        yield 'customer name with diacritics and allowed punctuation' => [
            self::validPayload(['customer_name' => 'Zoë Ñuñez-O’Brien & Co. (Łódź)/PL']),
        ];

        yield 'customer name of 255 characters' => [self::validPayload(['customer_name' => str_repeat('a', 255)])];

        yield 'customer name in a non-latin script' => [self::validPayload(['customer_name' => '株式会社 東京'])];

        yield 'product name with punctuation and currency symbols' => [
            self::validPayload(['product_lines' => [['product_name' => 'Café crème — 50% off €5 + tax', 'quantity' => 1, 'unit_price' => 1]]]),
        ];

        yield 'one hundred product lines' => [
            self::validPayload(['product_lines' => array_fill(0, 100, ['product_name' => 'Bolt', 'quantity' => 1, 'unit_price' => 1])]),
        ];

        yield 'null customer id' => [self::validPayload(['customer_id' => null])];

        yield 'minimum quantity and unit price' => [
            self::validPayload(['product_lines' => [['product_name' => 'Penny', 'quantity' => 1, 'unit_price' => 1]]]),
        ];
    }

    #[Test]
    public function itCreatesADraftInvoice(): void
    {
        $response = $this->postInvoice(self::validPayload(['customer_id' => '0193e5a4-7b1c-7c8e-9a2b-3c4d5e6f7a8b']));

        $response->assertCreated();
        $id = $response->json('data.id');
        $this->assertIsString($id);

        $response
            ->assertHeader('Location', route('invoices.view', ['invoice' => $id]))
            ->assertHeader('Content-Type', 'application/json')
            ->assertExactJson([
                'data' => [
                    'id' => $id,
                    'status' => 'draft',
                    'customer' => [
                        'id' => '0193e5a4-7b1c-7c8e-9a2b-3c4d5e6f7a8b',
                        'name' => 'Acme Corporation',
                        'email' => 'billing@acme.test',
                    ],
                    'currency' => 'USD',
                    'product_lines' => [
                        [
                            'position' => 1,
                            'product_name' => 'Widget',
                            'quantity' => 2,
                            'unit_price' => ['amount' => '1999', 'currency' => 'USD', 'formatted' => '$19.99'],
                            'total_unit_price' => ['amount' => '3998', 'currency' => 'USD', 'formatted' => '$39.98'],
                        ],
                        [
                            'position' => 2,
                            'product_name' => 'Gadget',
                            'quantity' => 1,
                            'unit_price' => ['amount' => '500', 'currency' => 'USD', 'formatted' => '$5.00'],
                            'total_unit_price' => ['amount' => '500', 'currency' => 'USD', 'formatted' => '$5.00'],
                        ],
                    ],
                    'total_price' => ['amount' => '4498', 'currency' => 'USD', 'formatted' => '$44.98'],
                    'created_at' => '2026-12-18T10:15:30.123+00:00',
                    'updated_at' => '2026-12-18T10:15:30.123+00:00',
                    'links' => [
                        'self' => route('invoices.view', ['invoice' => $id]),
                        'send' => route('invoices.send', ['invoice' => $id]),
                    ],
                ],
            ]);
    }

    #[Test]
    public function itAssignsATimeOrderedUuidV7(): void
    {
        $id = $this->createInvoice();

        $fields = Uuid::fromString($id)->getFields();

        $this->assertInstanceOf(FieldsInterface::class, $fields);
        $this->assertSame(7, $fields->getVersion());
        $this->assertSame(strtolower($id), $id);
    }

    #[Test]
    public function itPersistsTheInvoiceWithoutQueueingANotification(): void
    {
        $id = $this->createInvoice();

        $this->assertDatabaseHas(DatabaseInvoiceRepository::INVOICES, ['id' => $id, 'status' => 'draft', 'version' => 1]);
        $this->assertDatabaseCount(DatabaseInvoiceRepository::PRODUCT_LINES, 2);
        $this->assertSame(0, DB::table(DatabaseNotificationOutbox::TABLE)->count());
    }

    #[Test]
    public function itAllowsAnInvoiceWithoutProductLines(): void
    {
        $this->postInvoice(self::validPayload(['product_lines' => []]))
            ->assertCreated()
            ->assertJsonPath('data.status', 'draft')
            ->assertJsonPath('data.product_lines', [])
            ->assertJsonPath('data.total_price', ['amount' => '0', 'currency' => 'USD', 'formatted' => '$0.00']);
    }

    #[Test]
    public function itTreatsTheCustomerIdAsOptional(): void
    {
        $this->postInvoice(self::validPayload())
            ->assertCreated()
            ->assertJsonPath('data.customer.id', null);
    }

    #[Test]
    public function itNormalizesTheCustomerIdToLowercase(): void
    {
        $this->postInvoice(self::validPayload(['customer_id' => '0193E5A4-7B1C-7C8E-9A2B-3C4D5E6F7A8B']))
            ->assertCreated()
            ->assertJsonPath('data.customer.id', '0193e5a4-7b1c-7c8e-9a2b-3c4d5e6f7a8b');
    }

    #[Test]
    public function itTrimsAndNormalizesNamesToNfc(): void
    {
        $this->postInvoice(self::validPayload([
            'customer_name' => "  Cafe\u{0301} Ltd  ",
            'customer_email' => ' billing@acme.test ',
            'product_lines' => [['product_name' => "  Cre\u{0300}me  ", 'quantity' => 1, 'unit_price' => 100]],
        ]))
            ->assertCreated()
            ->assertJsonPath('data.customer.name', "Caf\u{00E9} Ltd")
            ->assertJsonPath('data.customer.email', 'billing@acme.test')
            ->assertJsonPath('data.product_lines.0.product_name', "Cr\u{00E8}me");
    }

    #[Test]
    public function itComputesAnExactTotalForTheLargestAmounts(): void
    {
        $response = $this->postInvoice(self::validPayload([
            'product_lines' => [['product_name' => 'Galaxy', 'quantity' => PHP_INT_MAX, 'unit_price' => PHP_INT_MAX]],
        ]));

        $response
            ->assertCreated()
            ->assertJsonPath('data.product_lines.0.quantity', PHP_INT_MAX)
            ->assertJsonPath('data.product_lines.0.unit_price', [
                'amount' => '9223372036854775807',
                'currency' => 'USD',
                'formatted' => '$92,233,720,368,547,758.07',
            ])
            ->assertJsonPath('data.product_lines.0.total_unit_price.amount', '85070591730234615847396907784232501249')
            ->assertJsonPath('data.total_price', [
                'amount' => '85070591730234615847396907784232501249',
                'currency' => 'USD',
                'formatted' => '$850,705,917,302,346,158,473,969,077,842,325,012.49',
            ]);

        $id = $response->json('data.id');
        $this->assertIsString($id);

        $this->viewInvoice($id)
            ->assertOk()
            ->assertJsonPath('data.product_lines.0.quantity', PHP_INT_MAX)
            ->assertJsonPath('data.total_price.amount', '85070591730234615847396907784232501249');
    }

    #[Test]
    public function itSumsSeveralLargeLinesBeyondTheIntegerRange(): void
    {
        $this->postInvoice(self::validPayload([
            'product_lines' => [
                ['product_name' => 'First', 'quantity' => 1, 'unit_price' => PHP_INT_MAX],
                ['product_name' => 'Second', 'quantity' => 1, 'unit_price' => PHP_INT_MAX],
            ],
        ]))
            ->assertCreated()
            ->assertJsonPath('data.total_price.amount', '18446744073709551614');
    }

    #[Test]
    public function itKeepsTheProductLineOrderAndPositions(): void
    {
        $names = ['Zulu', 'Alpha', 'Mike', 'Bravo', 'Yankee'];
        $lines = array_map(
            static fn(string $name): array => ['product_name' => $name, 'quantity' => 1, 'unit_price' => 1],
            $names,
        );

        $id = $this->createInvoice(['product_lines' => $lines]);

        $response = $this->viewInvoice($id)->assertOk();

        $this->assertSame($names, $response->json('data.product_lines.*.product_name'));
        $this->assertSame([1, 2, 3, 4, 5], $response->json('data.product_lines.*.position'));
    }

    /**
     * @param array<string, mixed> $payload
     */
    #[Test]
    #[DataProvider('acceptedEdgeCasePayloads')]
    public function itAcceptsEdgeCasePayloads(array $payload): void
    {
        $this->postInvoice($payload)
            ->assertCreated()
            ->assertJsonPath('data.status', 'draft');
    }
}
