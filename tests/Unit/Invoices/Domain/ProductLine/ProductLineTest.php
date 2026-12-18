<?php

declare(strict_types=1);

namespace Tests\Unit\Invoices\Domain\ProductLine;

use Modules\Invoices\Domain\ProductLine\ProductLine;
use Modules\Invoices\Domain\ProductLine\ProductName;
use Modules\Invoices\Domain\ProductLine\Quantity;
use Modules\Invoices\Domain\ProductLine\UnitPrice;
use Money\Currency;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

#[CoversClass(ProductLine::class)]
final class ProductLineTest extends TestCase
{
    /**
     * @return iterable<string, array{int, int, string}>
     */
    public static function totals(): iterable
    {
        yield 'single unit' => [1, 1, '1'];
        yield 'typical' => [3, 1_999, '5997'];
        yield 'max quantity of one cent' => [PHP_INT_MAX, 1, '9223372036854775807'];
        yield 'one unit at max price' => [1, PHP_INT_MAX, '9223372036854775807'];
        yield 'overflowing int' => [2, PHP_INT_MAX, '18446744073709551614'];
        yield 'max quantity at max price' => [PHP_INT_MAX, PHP_INT_MAX, '85070591730234615847396907784232501249'];
    }

    #[Test]
    public function itExposesItsParts(): void
    {
        $name = ProductName::fromString('Widget', 1);
        $quantity = Quantity::of(3, 1);
        $unitPrice = UnitPrice::ofMinorUnits(250, new Currency('USD'), 1);

        $line = new ProductLine(1, $name, $quantity, $unitPrice);

        $this->assertSame(1, $line->position);
        $this->assertSame($name, $line->name);
        $this->assertSame($quantity, $line->quantity);
        $this->assertSame($unitPrice, $line->unitPrice);
    }

    #[Test]
    #[DataProvider('totals')]
    public function itComputesTheTotalExactly(int $quantity, int $unitPrice, string $expected): void
    {
        $line = new ProductLine(
            1,
            ProductName::fromString('Widget', 1),
            Quantity::of($quantity, 1),
            UnitPrice::ofMinorUnits($unitPrice, new Currency('USD'), 1),
        );

        $this->assertSame($expected, $line->total->getAmount());
        $this->assertSame('USD', $line->total->getCurrency()->getCode());
    }
}
