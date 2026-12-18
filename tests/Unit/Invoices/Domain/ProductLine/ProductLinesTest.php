<?php

declare(strict_types=1);

namespace Tests\Unit\Invoices\Domain\ProductLine;

use Modules\Invoices\Domain\Exception\InvalidInvoiceData;
use Modules\Invoices\Domain\ProductLine\ProductLine;
use Modules\Invoices\Domain\ProductLine\ProductLines;
use Money\Currency;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Tests\Unit\Invoices\Fixture\InvoiceMother;

#[CoversClass(ProductLines::class)]
final class ProductLinesTest extends TestCase
{
    /**
     * @return iterable<string, array{int, string}>
     */
    public static function maximalLineCounts(): iterable
    {
        yield 'one line' => [1, '85070591730234615847396907784232501249'];
        yield 'two lines' => [2, '170141183460469231694793815568465002498'];
        yield 'maximum number of lines' => [ProductLines::MAX_LINES, '8507059173023461584739690778423250124900'];
    }

    /**
     * @return iterable<string, array{list<int>}>
     */
    public static function invalidPositions(): iterable
    {
        yield 'starting at two' => [[2, 3]];
        yield 'gap' => [[1, 3]];
        yield 'duplicate' => [[1, 1]];
        yield 'reversed' => [[2, 1]];
    }

    /**
     * @return list<ProductLine>
     */
    private static function lines(int $count): array
    {
        return array_map(static fn(int $position): ProductLine => InvoiceMother::line($position), range(1, $count));
    }

    /**
     * @return list<ProductLine>
     */
    private static function maximalLines(int $count): array
    {
        return array_map(
            static fn(int $position): ProductLine => InvoiceMother::line($position, PHP_INT_MAX, PHP_INT_MAX),
            range(1, $count),
        );
    }

    #[Test]
    public function anEmptyCollectionHasAZeroTotalInTheGivenCurrency(): void
    {
        $lines = ProductLines::empty(new Currency('EUR'));

        $this->assertTrue($lines->isEmpty());
        $this->assertCount(0, $lines);
        $this->assertSame([], $lines->toList());
        $this->assertSame('0', $lines->total->getAmount());
        $this->assertSame('EUR', $lines->total->getCurrency()->getCode());
    }

    #[Test]
    public function ofWithoutLinesIsEmpty(): void
    {
        $lines = ProductLines::of(InvoiceMother::usd(), []);

        $this->assertTrue($lines->isEmpty());
        $this->assertSame('0', $lines->total->getAmount());
    }

    #[Test]
    public function itKeepsLinesInOrderAndSumsTheirTotals(): void
    {
        $first = InvoiceMother::line(1, 2, 1_000);
        $second = InvoiceMother::line(2, 3, 333);

        $lines = ProductLines::of(InvoiceMother::usd(), [$first, $second]);

        $this->assertFalse($lines->isEmpty());
        $this->assertCount(2, $lines);
        $this->assertSame([$first, $second], $lines->toList());
        $this->assertSame([$first, $second], iterator_to_array($lines));
        $this->assertSame('2999', $lines->total->getAmount());
        $this->assertSame('USD', $lines->total->getCurrency()->getCode());
    }

    #[Test]
    #[DataProvider('maximalLineCounts')]
    public function itSumsManyMaximalLinesExactly(int $count, string $expected): void
    {
        $lines = ProductLines::of(InvoiceMother::usd(), self::maximalLines($count));

        $this->assertCount($count, $lines);
        $this->assertSame($expected, $lines->total->getAmount());
    }

    #[Test]
    public function itAcceptsExactlyTheMaximumNumberOfLines(): void
    {
        $this->assertCount(100, ProductLines::of(InvoiceMother::usd(), self::lines(100)));
    }

    #[Test]
    public function itRejectsMoreThanTheMaximumNumberOfLines(): void
    {
        try {
            ProductLines::of(InvoiceMother::usd(), self::lines(101));
            $this->fail('Expected InvalidInvoiceData.');
        } catch (InvalidInvoiceData $exception) {
            $this->assertSame('product_lines', $exception->field);
            $this->assertSame('Product lines must not contain more than 100 lines.', $exception->getMessage());
        }
    }

    /**
     * @param list<int> $positions
     */
    #[Test]
    #[DataProvider('invalidPositions')]
    public function itRejectsPositionsThatAreNotConsecutiveFromOne(array $positions): void
    {
        $this->expectExceptionObject(InvalidInvoiceData::productLines('must have consecutive positions starting at 1'));

        ProductLines::of(
            InvoiceMother::usd(),
            array_map(static fn(int $position): ProductLine => InvoiceMother::line($position), $positions),
        );
    }

    #[Test]
    public function itRejectsLinesInAnotherCurrency(): void
    {
        $this->expectExceptionObject(InvalidInvoiceData::currency('USD', 'EUR'));

        ProductLines::of(InvoiceMother::usd(), [
            InvoiceMother::line(1),
            InvoiceMother::line(2, currency: new Currency('EUR')),
        ]);
    }
}
