<?php

declare(strict_types=1);

namespace Tests\Unit\Invoices\Domain;

use Modules\Invoices\Domain\Exception\InvalidInvoiceData;
use Modules\Invoices\Domain\InvoiceId;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Ramsey\Uuid\Uuid;

#[CoversClass(InvoiceId::class)]
final class InvoiceIdTest extends TestCase
{
    /**
     * @return iterable<string, array{string}>
     */
    public static function invalidValues(): iterable
    {
        yield 'empty string' => [''];
        yield 'plain text' => ['not-a-uuid'];
        yield 'too short' => ['0193e4a0-7b1c-7c3d-9e8f-123456789ab'];
        yield 'too long' => ['0193e4a0-7b1c-7c3d-9e8f-123456789abcd'];
        yield 'non hex character' => ['0193e4a0-7b1c-7c3d-9e8f-123456789abz'];
        yield 'sql injection' => ["' OR 1=1 --"];
    }

    #[Test]
    public function itIsCreatedFromAValidUuidString(): void
    {
        $id = InvoiceId::fromString('0193e4a0-7b1c-7c3d-9e8f-123456789abc');

        $this->assertSame('0193e4a0-7b1c-7c3d-9e8f-123456789abc', $id->toString());
        $this->assertSame('0193e4a0-7b1c-7c3d-9e8f-123456789abc', (string) $id);
    }

    #[Test]
    public function itNormalizesUppercaseUuidsToLowercase(): void
    {
        $id = InvoiceId::fromString('0193E4A0-7B1C-7C3D-9E8F-123456789ABC');

        $this->assertSame('0193e4a0-7b1c-7c3d-9e8f-123456789abc', $id->toString());
    }

    #[Test]
    public function itIsCreatedFromAUuidObject(): void
    {
        $uuid = Uuid::uuid7();

        $id = InvoiceId::fromUuid($uuid);

        $this->assertSame($uuid, $id->uuid);
        $this->assertSame($uuid->toString(), $id->toString());
    }

    #[Test]
    public function idsWithTheSameUuidAreEqual(): void
    {
        $id = InvoiceId::fromString('0193e4a0-7b1c-7c3d-9e8f-123456789abc');

        $this->assertTrue($id->equals(InvoiceId::fromString('0193E4A0-7B1C-7C3D-9E8F-123456789ABC')));
        $this->assertFalse($id->equals(InvoiceId::fromString('0193e4a0-7b1c-7c3d-9e8f-123456789abd')));
    }

    #[Test]
    #[DataProvider('invalidValues')]
    public function itRejectsValuesThatAreNotUuids(string $value): void
    {
        try {
            InvoiceId::fromString($value);
            $this->fail('Expected InvalidInvoiceData.');
        } catch (InvalidInvoiceData $exception) {
            $this->assertSame('id', $exception->field);
            $this->assertStringContainsString('is not a valid invoice identifier', $exception->getMessage());
        }
    }
}
