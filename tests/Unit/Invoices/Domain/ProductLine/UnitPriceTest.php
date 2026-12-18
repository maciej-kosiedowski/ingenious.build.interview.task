<?php

declare(strict_types=1);

namespace Tests\Unit\Invoices\Domain\ProductLine;

use Modules\Invoices\Domain\Exception\InvalidInvoiceData;
use Modules\Invoices\Domain\ProductLine\UnitPrice;
use Money\Currency;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

#[CoversClass(UnitPrice::class)]
final class UnitPriceTest extends TestCase
{
    /**
     * @return iterable<string, array{int, string}>
     */
    public static function validAmounts(): iterable
    {
        yield 'one cent' => [1, '1'];
        yield 'typical' => [123_456, '123456'];
        yield 'above float precision' => [9_007_199_254_740_993, '9007199254740993'];
        yield 'php int max' => [PHP_INT_MAX, '9223372036854775807'];
    }

    /**
     * @return iterable<string, array{int}>
     */
    public static function invalidAmounts(): iterable
    {
        yield 'zero' => [0];
        yield 'minus one' => [-1];
        yield 'php int min' => [PHP_INT_MIN];
    }

    #[Test]
    #[DataProvider('validAmounts')]
    public function itAcceptsPositiveMinorUnits(int $amount, string $expected): void
    {
        $price = UnitPrice::ofMinorUnits($amount, new Currency('USD'), 1);

        $this->assertSame($expected, $price->money->getAmount());
        $this->assertSame('USD', $price->money->getCurrency()->getCode());
        $this->assertSame($amount, $price->minorUnits());
    }

    #[Test]
    #[DataProvider('invalidAmounts')]
    public function itRejectsZeroAndNegativeAmounts(int $amount): void
    {
        try {
            UnitPrice::ofMinorUnits($amount, new Currency('USD'), 2);
            $this->fail('Expected InvalidInvoiceData.');
        } catch (InvalidInvoiceData $exception) {
            $this->assertSame('product_lines.1.unit_price', $exception->field);
            $this->assertSame(sprintf('Unit price must be a positive integer, %d given.', $amount), $exception->getMessage());
        }
    }
}
