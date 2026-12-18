<?php

declare(strict_types=1);

namespace Tests\Unit\Invoices\Domain\ProductLine;

use Modules\Invoices\Domain\Exception\InvalidInvoiceData;
use Modules\Invoices\Domain\ProductLine\Quantity;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

#[CoversClass(Quantity::class)]
final class QuantityTest extends TestCase
{
    /**
     * @return iterable<string, array{int}>
     */
    public static function validQuantities(): iterable
    {
        yield 'minimum' => [Quantity::MIN];
        yield 'typical' => [12];
        yield 'php int max' => [PHP_INT_MAX];
    }

    /**
     * @return iterable<string, array{int}>
     */
    public static function invalidQuantities(): iterable
    {
        yield 'zero' => [0];
        yield 'minus one' => [-1];
        yield 'php int min' => [PHP_INT_MIN];
    }

    #[Test]
    #[DataProvider('validQuantities')]
    public function itAcceptsPositiveIntegers(int $value): void
    {
        $this->assertSame($value, Quantity::of($value, 1)->value);
    }

    #[Test]
    #[DataProvider('invalidQuantities')]
    public function itRejectsZeroAndNegativeValues(int $value): void
    {
        try {
            Quantity::of($value, 4);
            $this->fail('Expected InvalidInvoiceData.');
        } catch (InvalidInvoiceData $exception) {
            $this->assertSame('product_lines.3.quantity', $exception->field);
            $this->assertSame(sprintf('Quantity must be a positive integer, %d given.', $value), $exception->getMessage());
        }
    }
}
