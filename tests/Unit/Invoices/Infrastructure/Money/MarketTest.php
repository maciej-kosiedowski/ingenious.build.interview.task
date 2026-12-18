<?php

declare(strict_types=1);

namespace Tests\Unit\Invoices\Infrastructure\Money;

use Modules\Invoices\Infrastructure\Money\Market;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\RequiresPhpExtension;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

#[CoversClass(Market::class)]
#[RequiresPhpExtension('intl')]
final class MarketTest extends TestCase
{
    /**
     * @return iterable<string, array{string, string}>
     */
    public static function locales(): iterable
    {
        yield 'united states' => ['en_US', 'USD'];
        yield 'germany' => ['de_DE', 'EUR'];
        yield 'poland' => ['pl_PL', 'PLN'];
        yield 'united kingdom' => ['en_GB', 'GBP'];
        yield 'japan' => ['ja_JP', 'JPY'];
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function localesWithoutCurrency(): iterable
    {
        yield 'language without region' => ['en'];
        yield 'another language without region' => ['de'];
        yield 'region that is not a country' => ['en_150'];
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function malformedLocales(): iterable
    {
        yield 'word' => ['invalid'];
        yield 'unknown language and region' => ['xx_YY'];
        yield 'empty' => [''];
        yield 'blank' => ['   '];
    }

    #[Test]
    #[DataProvider('locales')]
    public function itDerivesTheCurrencyFromTheLocaleRegion(string $locale, string $currency): void
    {
        $market = Market::fromLocale($locale);

        $this->assertSame($locale, $market->locale);
        $this->assertSame($currency, $market->currency->getCode());
    }

    #[Test]
    #[DataProvider('localesWithoutCurrency')]
    public function itRejectsLocalesWithoutACurrency(string $locale): void
    {
        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage(sprintf('Locale "%s" does not define a currency.', $locale));

        Market::fromLocale($locale);
    }

    #[Test]
    #[DataProvider('malformedLocales')]
    public function itRejectsMalformedLocales(string $locale): void
    {
        $this->expectException(\InvalidArgumentException::class);

        Market::fromLocale($locale);
    }
}
