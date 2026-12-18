<?php

declare(strict_types=1);

namespace Tests\Unit\Invoices\Infrastructure\Money;

use Modules\Invoices\Infrastructure\Money\IntlMoneyFormatter;
use Modules\Invoices\Infrastructure\Money\Market;
use Money\Money;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\RequiresPhpExtension;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

#[CoversClass(IntlMoneyFormatter::class)]
#[RequiresPhpExtension('intl')]
final class IntlMoneyFormatterTest extends TestCase
{
    /**
     * @return iterable<string, array{numeric-string, string}>
     */
    public static function enUsAmounts(): iterable
    {
        yield 'zero' => ['0', '$0.00'];
        yield 'one cent' => ['1', '$0.01'];
        yield 'below one thousand' => ['99999', '$999.99'];
        yield 'with grouping' => ['123456', '$1,234.56'];
        yield 'negative' => ['-123456', '-$1,234.56'];
        yield 'php int max' => ['9223372036854775807', '$92,233,720,368,547,758.07'];
        yield 'float safe limit' => ['999999999999999', '$9,999,999,999,999.99'];
        yield 'one above the float safe limit' => ['1000000000000000', '$10,000,000,000,000.00'];
        yield 'cents lost by a float below 2^53' => ['8829676881343315', '$88,296,768,813,433.15'];
        yield 'one below 2^53' => ['9007199254740991', '$90,071,992,547,409.91'];
        yield 'one above 2^53' => ['9007199254740993', '$90,071,992,547,409.93'];
        yield 'negative above the float safe limit' => ['-9007199254740993', '-$90,071,992,547,409.93'];
        yield 'round amount above the limit' => ['100000000000000000000', '$1,000,000,000,000,000,000.00'];
        yield 'php int max squared' => [
            '85070591730234615847396907784232501249',
            '$850,705,917,302,346,158,473,969,077,842,325,012.49',
        ];
        yield 'hundred lines of php int max squared' => [
            '8507059173023461584739690778423250124900',
            '$85,070,591,730,234,615,847,396,907,784,232,501,249.00',
        ];
    }

    /**
     * @return iterable<string, array{numeric-string, string}>
     */
    public static function deDeAmounts(): iterable
    {
        yield 'with grouping' => ['123456', "1.234,56\u{00A0}€"];
        yield 'negative' => ['-123456', "-1.234,56\u{00A0}€"];
        yield 'float safe limit' => ['999999999999999', "9.999.999.999.999,99\u{00A0}€"];
        yield 'one above the float safe limit' => ['1000000000000001', "10.000.000.000.000,01\u{00A0}€"];
        yield 'one below 2^53' => ['9007199254740991', "90.071.992.547.409,91\u{00A0}€"];
        yield 'php int max squared' => [
            '85070591730234615847396907784232501249',
            "850.705.917.302.346.158.473.969.077.842.325.012,49\u{00A0}€",
        ];
    }

    /**
     * @return iterable<string, array{numeric-string}>
     */
    public static function amountsAboveTheFloatSafeLimit(): iterable
    {
        foreach (['1000000000000001', '7036874417766401', '8829676881343315', '9007199254740991', '9223372036854775807'] as $amount) {
            yield $amount => [$amount];
            yield '-' . $amount => ['-' . $amount];
        }
    }

    /**
     * @param numeric-string $minorUnits
     */
    #[Test]
    #[DataProvider('enUsAmounts')]
    public function itFormatsAmountsForTheUnitedStates(string $minorUnits, string $expected): void
    {
        $market = Market::fromLocale('en_US');

        $this->assertSame($expected, new IntlMoneyFormatter($market)->format(new Money($minorUnits, $market->currency)));
    }

    /**
     * @param numeric-string $minorUnits
     */
    #[Test]
    #[DataProvider('deDeAmounts')]
    public function itFormatsAmountsForGermany(string $minorUnits, string $expected): void
    {
        $market = Market::fromLocale('de_DE');

        $this->assertSame($expected, new IntlMoneyFormatter($market)->format(new Money($minorUnits, $market->currency)));
    }

    #[Test]
    public function exactFormattingMatchesIntlRightAtTheBoundary(): void
    {
        $market = Market::fromLocale('en_US');
        $formatter = new IntlMoneyFormatter($market);
        $limit = new Money(IntlMoneyFormatter::MAX_FLOAT_SAFE_MINOR_UNITS, $market->currency);
        $aboveLimit = $limit->add(new Money(1, $market->currency));

        $this->assertSame('$9,999,999,999,999.99', $formatter->format($limit));
        $this->assertSame('$10,000,000,000,000.00', $formatter->format($aboveLimit));
    }

    /**
     * @param numeric-string $minorUnits
     */
    #[Test]
    #[DataProvider('amountsAboveTheFloatSafeLimit')]
    public function itKeepsEveryDigitOfLargeAmounts(string $minorUnits): void
    {
        $market = Market::fromLocale('en_US');

        $formatted = new IntlMoneyFormatter($market)->format(new Money($minorUnits, $market->currency));

        $this->assertSame(ltrim($minorUnits, '-'), preg_replace('/\D/', '', $formatted));
        $this->assertSame(str_starts_with($minorUnits, '-'), str_starts_with($formatted, '-'));
    }

    #[Test]
    public function itFormatsAmountsInTheCurrencyOfTheMoneyRatherThanTheMarket(): void
    {
        $formatter = new IntlMoneyFormatter(Market::fromLocale('en_US'));

        $this->assertSame('€1,234.56', $formatter->format(Money::EUR('123456')));
        $this->assertSame('€90,071,992,547,409.93', $formatter->format(Money::EUR('9007199254740993')));
    }
}
