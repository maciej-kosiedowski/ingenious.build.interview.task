<?php

declare(strict_types=1);

namespace Tests\Unit\Invoices\Domain\Customer;

use Modules\Invoices\Domain\Customer\CustomerId;
use Modules\Invoices\Domain\Exception\InvalidInvoiceData;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

#[CoversClass(CustomerId::class)]
final class CustomerIdTest extends TestCase
{
    /**
     * @return iterable<string, array{string}>
     */
    public static function invalidValues(): iterable
    {
        yield 'empty string' => [''];
        yield 'numeric id' => ['42'];
        yield 'uuid with braces' => ['{0193e4a0-7b1c-7c3d-9e8f-123456789abc'];
        yield 'uuid with trailing space' => ['0193e4a0-7b1c-7c3d-9e8f-123456789abc '];
    }

    #[Test]
    public function itStoresAValidUuidInLowercase(): void
    {
        $id = CustomerId::fromString('0193E4A0-7B1C-7C3D-9E8F-123456789ABC');

        $this->assertSame('0193e4a0-7b1c-7c3d-9e8f-123456789abc', $id->value);
    }

    #[Test]
    public function idsWithTheSameValueAreEqualRegardlessOfCase(): void
    {
        $id = CustomerId::fromString('0193e4a0-7b1c-7c3d-9e8f-123456789abc');

        $this->assertTrue($id->equals(CustomerId::fromString('0193E4A0-7B1C-7C3D-9E8F-123456789ABC')));
        $this->assertFalse($id->equals(CustomerId::fromString('0193e4a0-7b1c-7c3d-9e8f-123456789abd')));
    }

    #[Test]
    #[DataProvider('invalidValues')]
    public function itRejectsValuesThatAreNotUuids(string $value): void
    {
        try {
            CustomerId::fromString($value);
            $this->fail('Expected InvalidInvoiceData.');
        } catch (InvalidInvoiceData $exception) {
            $this->assertSame('customer_id', $exception->field);
        }
    }
}
