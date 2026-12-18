<?php

declare(strict_types=1);

namespace Tests\Feature\Invoices\Http;

use Modules\Invoices\Infrastructure\Persistence\DatabaseInvoiceRepository;
use Modules\Invoices\Presentation\Http\Requests\CreateInvoiceRequest;
use Modules\Shared\Presentation\Http\ProblemDetails;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

#[CoversClass(CreateInvoiceRequest::class)]
#[CoversClass(ProblemDetails::class)]
final class CreateInvoiceValidationTest extends TestCase
{
    private const string LINE = '{"product_name":"Widget","quantity":%s,"unit_price":%s}';

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function invalidBodies(): iterable
    {
        yield 'customer name missing' => [self::body(without: ['customer_name']), 'customer_name'];
        yield 'customer name empty' => [self::body(['customer_name' => '']), 'customer_name'];
        yield 'customer name only whitespace' => [self::body(['customer_name' => "  \t "]), 'customer_name'];
        yield 'customer name null' => [self::body(['customer_name' => null]), 'customer_name'];
        yield 'customer name not a string' => [self::body(['customer_name' => 12345]), 'customer_name'];
        yield 'customer name as array' => [self::body(['customer_name' => ['Acme']]), 'customer_name'];
        yield 'customer name with emoji' => [self::body(['customer_name' => 'Acme 🚀']), 'customer_name'];
        yield 'customer name with bell control character' => [self::body(['customer_name' => "Acme\u{0007}Corp"]), 'customer_name'];
        yield 'customer name with null byte' => [self::body(['customer_name' => "Acme\u{0000}Corp"]), 'customer_name'];
        yield 'customer name with inner tab' => [self::body(['customer_name' => "Acme\tCorp"]), 'customer_name'];
        yield 'customer name with inner newline' => [self::body(['customer_name' => "Acme\nCorp"]), 'customer_name'];
        yield 'customer name with zero width space' => [self::body(['customer_name' => "Acme\u{200B}Corp"]), 'customer_name'];
        yield 'customer name with right-to-left override' => [self::body(['customer_name' => "Acme\u{202E}Corp"]), 'customer_name'];
        yield 'customer name with markup' => [self::body(['customer_name' => '<script>alert(1)</script>']), 'customer_name'];
        yield 'customer name with symbols' => [self::body(['customer_name' => 'Acme™ $ Corp']), 'customer_name'];
        yield 'customer name without letters' => [self::body(['customer_name' => '12345']), 'customer_name'];
        yield 'customer name of 256 characters' => [self::body(['customer_name' => str_repeat('a', 256)]), 'customer_name'];
        yield 'customer name of 256 multibyte characters' => [self::body(['customer_name' => str_repeat('ż', 256)]), 'customer_name'];
        yield 'customer email missing' => [self::body(without: ['customer_email']), 'customer_email'];
        yield 'customer email empty' => [self::body(['customer_email' => '']), 'customer_email'];
        yield 'customer email without at sign' => [self::body(['customer_email' => 'billing.acme.test']), 'customer_email'];
        yield 'customer email without domain' => [self::body(['customer_email' => 'billing@']), 'customer_email'];
        yield 'customer email with spaces' => [self::body(['customer_email' => 'bill ing@acme.test']), 'customer_email'];
        yield 'customer email with two at signs' => [self::body(['customer_email' => 'a@b@acme.test']), 'customer_email'];
        yield 'customer email not a string' => [self::body(['customer_email' => 42]), 'customer_email'];
        yield 'customer email of 255 characters' => [self::body(['customer_email' => str_repeat('a', 243) . '@example.com']), 'customer_email'];
        yield 'customer id not a uuid' => [self::body(['customer_id' => 'not-a-uuid']), 'customer_id'];
        yield 'customer id as integer' => [self::body(['customer_id' => 42]), 'customer_id'];
        yield 'customer id uuid with trailing garbage' => [self::body(['customer_id' => '0193e5a4-7b1c-7c8e-9a2b-3c4d5e6f7a8bX']), 'customer_id'];
        yield 'status draft provided' => [self::body(['status' => 'draft']), 'status'];
        yield 'status sent-to-client provided' => [self::body(['status' => 'sent-to-client']), 'status'];
        yield 'product lines missing' => [self::body(without: ['product_lines']), 'product_lines'];
        yield 'product lines null' => [self::body(['product_lines' => null]), 'product_lines'];
        yield 'product lines as string' => [self::body(['product_lines' => 'Widget']), 'product_lines'];
        yield 'product lines as object' => [
            self::body(['product_lines' => ['first' => ['product_name' => 'Widget', 'quantity' => 1, 'unit_price' => 1]]]),
            'product_lines',
        ];
        yield 'product lines with 101 items' => [
            self::body(['product_lines' => array_fill(0, 101, ['product_name' => 'Bolt', 'quantity' => 1, 'unit_price' => 1])]),
            'product_lines',
        ];
        yield 'product line as string' => [self::body(['product_lines' => ['Widget']]), 'product_lines.0'];
        yield 'product line with extra key' => [
            self::body(['product_lines' => [['product_name' => 'Widget', 'quantity' => 1, 'unit_price' => 1, 'discount' => 5]]]),
            'product_lines.0',
        ];
        yield 'second product line invalid' => [
            self::body(['product_lines' => [
                ['product_name' => 'Widget', 'quantity' => 1, 'unit_price' => 1],
                ['product_name' => 'Gadget', 'quantity' => 0, 'unit_price' => 1],
            ]]),
            'product_lines.1.quantity',
        ];
        yield 'product name missing' => [self::body(['product_lines' => [['quantity' => 1, 'unit_price' => 1]]]), 'product_lines.0.product_name'];
        yield 'product name empty' => [self::line(['product_name' => '']), 'product_lines.0.product_name'];
        yield 'product name not a string' => [self::line(['product_name' => 7]), 'product_lines.0.product_name'];
        yield 'product name with markup' => [self::line(['product_name' => '<script>alert(1)</script>']), 'product_lines.0.product_name'];
        yield 'product name with backtick' => [self::line(['product_name' => 'rm `id`']), 'product_lines.0.product_name'];
        yield 'product name with emoji' => [self::line(['product_name' => 'Box 📦']), 'product_lines.0.product_name'];
        yield 'product name with control character' => [self::line(['product_name' => "Box\u{0007}"]), 'product_lines.0.product_name'];
        yield 'product name with inner newline' => [self::line(['product_name' => "Big\nBox"]), 'product_lines.0.product_name'];
        yield 'product name with zero width joiner' => [self::line(['product_name' => "Big\u{200D}Box"]), 'product_lines.0.product_name'];
        yield 'product name of 256 characters' => [self::line(['product_name' => str_repeat('b', 256)]), 'product_lines.0.product_name'];
        yield 'quantity missing' => [self::body(['product_lines' => [['product_name' => 'Widget', 'unit_price' => 1]]]), 'product_lines.0.quantity'];
        yield 'quantity zero' => [self::rawLine('0', '1'), 'product_lines.0.quantity'];
        yield 'quantity negative' => [self::rawLine('-1', '1'), 'product_lines.0.quantity'];
        yield 'quantity smallest integer' => [self::rawLine((string) PHP_INT_MIN, '1'), 'product_lines.0.quantity'];
        yield 'quantity float with zero fraction' => [self::rawLine('5.0', '1'), 'product_lines.0.quantity'];
        yield 'quantity fraction' => [self::rawLine('1.5', '1'), 'product_lines.0.quantity'];
        yield 'quantity exponent notation' => [self::rawLine('1e3', '1'), 'product_lines.0.quantity'];
        yield 'quantity numeric string' => [self::rawLine('"5"', '1'), 'product_lines.0.quantity'];
        yield 'quantity true' => [self::rawLine('true', '1'), 'product_lines.0.quantity'];
        yield 'quantity false' => [self::rawLine('false', '1'), 'product_lines.0.quantity'];
        yield 'quantity null' => [self::rawLine('null', '1'), 'product_lines.0.quantity'];
        yield 'quantity array' => [self::rawLine('[5]', '1'), 'product_lines.0.quantity'];
        yield 'quantity 2^63' => [self::rawLine('9223372036854775808', '1'), 'product_lines.0.quantity'];
        yield 'quantity 2^64' => [self::rawLine('18446744073709551616', '1'), 'product_lines.0.quantity'];
        yield 'unit price missing' => [self::body(['product_lines' => [['product_name' => 'Widget', 'quantity' => 1]]]), 'product_lines.0.unit_price'];
        yield 'unit price zero' => [self::rawLine('1', '0'), 'product_lines.0.unit_price'];
        yield 'unit price negative' => [self::rawLine('1', '-1'), 'product_lines.0.unit_price'];
        yield 'unit price float with zero fraction' => [self::rawLine('1', '5.0'), 'product_lines.0.unit_price'];
        yield 'unit price decimal amount' => [self::rawLine('1', '19.99'), 'product_lines.0.unit_price'];
        yield 'unit price numeric string' => [self::rawLine('1', '"5"'), 'product_lines.0.unit_price'];
        yield 'unit price true' => [self::rawLine('1', 'true'), 'product_lines.0.unit_price'];
        yield 'unit price null' => [self::rawLine('1', 'null'), 'product_lines.0.unit_price'];
        yield 'unit price object' => [self::rawLine('1', '{"amount":5}'), 'product_lines.0.unit_price'];
        yield 'unit price 2^63' => [self::rawLine('1', '9223372036854775808'), 'product_lines.0.unit_price'];
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function nonAsciiEmailAddresses(): iterable
    {
        yield 'accented local part' => ['josé@example.com'];
        yield 'internationalized domain' => ['user@münchen.de'];
    }

    /**
     * @param array<string, mixed> $overrides
     * @param list<string> $without
     */
    private static function body(array $overrides = [], array $without = []): string
    {
        $payload = [
            'customer_name' => 'Acme Corporation',
            'customer_email' => 'billing@acme.test',
            'product_lines' => [['product_name' => 'Widget', 'quantity' => 1, 'unit_price' => 100]],
            ...$overrides,
        ];

        return json_encode(array_diff_key($payload, array_flip($without)), JSON_THROW_ON_ERROR);
    }

    /**
     * @param array<string, mixed> $overrides
     */
    private static function line(array $overrides): string
    {
        return self::body(['product_lines' => [['product_name' => 'Widget', 'quantity' => 1, 'unit_price' => 100, ...$overrides]]]);
    }

    private static function rawLine(string $quantity, string $unitPrice): string
    {
        return sprintf(
            '{"customer_name":"Acme Corporation","customer_email":"billing@acme.test","product_lines":[%s]}',
            sprintf(self::LINE, $quantity, $unitPrice),
        );
    }

    #[Test]
    #[DataProvider('invalidBodies')]
    public function itRejectsInvalidInputWithProblemDetails(string $body, string $field): void
    {
        $response = $this->call(
            'POST',
            route('invoices.create'),
            server: ['CONTENT_TYPE' => 'application/json', 'HTTP_ACCEPT' => 'application/json'],
            content: $body,
        );

        $response
            ->assertUnprocessable()
            ->assertHeader('Content-Type', ProblemDetails::MEDIA_TYPE)
            ->assertJsonPath('type', 'about:blank')
            ->assertJsonPath('title', 'Unprocessable Content')
            ->assertJsonPath('status', 422)
            ->assertJsonPath('detail', 'The request contains invalid data.');

        $errors = $response->json('errors');
        $this->assertIsArray($errors);
        $this->assertArrayHasKey($field, $errors, sprintf('Errors: %s', json_encode($errors)));
        $this->assertIsArray($errors[$field]);
        $this->assertNotEmpty($errors[$field]);
        $this->assertContainsOnlyString($errors[$field]);

        $this->assertDatabaseCount(DatabaseInvoiceRepository::INVOICES, 0);
    }

    #[Test]
    public function itReportsEveryInvalidFieldAtOnce(): void
    {
        $response = $this->postJson(route('invoices.create'), [
            'customer_name' => '',
            'customer_email' => 'nope',
            'status' => 'draft',
            'product_lines' => [['product_name' => '', 'quantity' => 0, 'unit_price' => '1']],
        ]);

        $response->assertUnprocessable();

        $errors = $response->json('errors');
        $this->assertIsArray($errors);
        $this->assertEqualsCanonicalizing(
            [
                'status',
                'customer_name',
                'customer_email',
                'product_lines.0.product_name',
                'product_lines.0.quantity',
                'product_lines.0.unit_price',
            ],
            array_keys($errors),
        );
    }

    #[Test]
    public function itUsesTheCustomValidationMessages(): void
    {
        $response = $this->postJson(route('invoices.create'), [
            'customer_name' => 'Acme 🚀',
            'customer_email' => 'billing@acme.test',
            'status' => 'draft',
            'product_lines' => [['product_name' => 'Widget', 'quantity' => '5', 'unit_price' => '5']],
        ]);

        $response
            ->assertUnprocessable()
            ->assertJsonPath('errors.status.0', 'Invoices are always created in draft status.')
            ->assertJsonPath('errors.customer_name.0', 'The customer name may contain letters, digits, spaces and . , \' ’ & ( ) - / only.');

        $errors = $response->json('errors');
        $this->assertIsArray($errors);
        $this->assertSame(['The quantity must be an integer.'], $errors['product_lines.0.quantity'] ?? null);
        $this->assertSame(['The unit price must be an integer amount in minor units (cents).'], $errors['product_lines.0.unit_price'] ?? null);
    }

    #[Test]
    #[DataProvider('nonAsciiEmailAddresses')]
    public function itRejectsNonAsciiEmailAddressesWithTheSameRulesAsTheDomain(string $email): void
    {
        $response = $this->postJson(route('invoices.create'), [
            'customer_name' => 'Acme Corporation',
            'customer_email' => $email,
            'product_lines' => [],
        ]);

        $response
            ->assertUnprocessable()
            ->assertHeader('Content-Type', ProblemDetails::MEDIA_TYPE)
            ->assertJsonPath('type', 'about:blank')
            ->assertJsonPath('status', 422);

        $errors = $response->json('errors');
        $this->assertIsArray($errors);
        $this->assertSame(['customer_email'], array_keys($errors));
        $this->assertDatabaseCount(DatabaseInvoiceRepository::INVOICES, 0);
    }

    #[Test]
    public function itCountsNameLengthAfterUnicodeNormalization(): void
    {
        $decomposed = str_repeat("e\u{0301}", 200);

        $this->postJson(route('invoices.create'), [
            'customer_name' => $decomposed,
            'customer_email' => 'billing@example.com',
            'product_lines' => [['product_name' => $decomposed, 'quantity' => 1, 'unit_price' => 1]],
        ])
            ->assertCreated()
            ->assertJsonPath('data.customer.name', str_repeat("\u{00E9}", 200))
            ->assertJsonPath('data.product_lines.0.product_name', str_repeat("\u{00E9}", 200));
    }

    #[Test]
    public function itRejectsAnEmptyBody(): void
    {
        $response = $this->call(
            'POST',
            route('invoices.create'),
            server: ['CONTENT_TYPE' => 'application/json', 'HTTP_ACCEPT' => 'application/json'],
            content: '',
        );

        $response->assertUnprocessable()->assertHeader('Content-Type', ProblemDetails::MEDIA_TYPE);

        $errors = $response->json('errors');
        $this->assertIsArray($errors);
        $this->assertArrayHasKey('customer_name', $errors);
        $this->assertArrayHasKey('customer_email', $errors);
        $this->assertArrayHasKey('product_lines', $errors);
    }
}
