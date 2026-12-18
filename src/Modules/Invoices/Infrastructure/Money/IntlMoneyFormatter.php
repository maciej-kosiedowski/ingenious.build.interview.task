<?php

declare(strict_types=1);

namespace Modules\Invoices\Infrastructure\Money;

use Modules\Invoices\Application\Money\MoneyFormatter;
use Money\Currencies\ISOCurrencies;
use Money\Formatter\DecimalMoneyFormatter;
use Money\Formatter\IntlMoneyFormatter as MoneyPhpIntlFormatter;
use Money\Money;

/**
 * Formats amounts with the ICU rules of the market locale, for example `$1,234.56` for `en_US`.
 *
 * ICU formats the amount as a float in major units. A float keeps any decimal number with at most 15 significant
 * digits exactly, so larger amounts are formatted from the exact decimal string with the separators, grouping and
 * affixes of the same locale.
 */
final readonly class IntlMoneyFormatter implements MoneyFormatter
{
    public const string MAX_FLOAT_SAFE_MINOR_UNITS = '999999999999999';

    private MoneyPhpIntlFormatter $intl;

    private DecimalMoneyFormatter $decimal;

    public function __construct(
        private Market $market,
    ) {
        $currencies = new ISOCurrencies();
        $this->intl = new MoneyPhpIntlFormatter($this->numberFormatter(), $currencies);
        $this->decimal = new DecimalMoneyFormatter($currencies);
    }

    #[\Override]
    public function format(Money $money): string
    {
        $limit = new Money(self::MAX_FLOAT_SAFE_MINOR_UNITS, $money->getCurrency());

        if ($money->absolute()->lessThanOrEqual($limit)) {
            return $this->intl->format($money);
        }

        return $this->formatExactly($money);
    }

    private function formatExactly(Money $money): string
    {
        $formatter = $this->numberFormatter();
        $formatter->setTextAttribute(\NumberFormatter::CURRENCY_CODE, $money->getCurrency()->getCode());

        $decimal = $this->decimal->format($money);
        $negative = str_starts_with($decimal, '-');
        [$integer, $fraction] = explode('.', ltrim($decimal, '-')) + [1 => ''];

        $number = $this->group($integer, $formatter);

        if ($fraction !== '') {
            $number .= $formatter->getSymbol(\NumberFormatter::MONETARY_SEPARATOR_SYMBOL);
            $number .= $fraction;
        }

        $prefix = $formatter->getTextAttribute($negative ? \NumberFormatter::NEGATIVE_PREFIX : \NumberFormatter::POSITIVE_PREFIX);
        $suffix = $formatter->getTextAttribute($negative ? \NumberFormatter::NEGATIVE_SUFFIX : \NumberFormatter::POSITIVE_SUFFIX);

        return (is_string($prefix) ? $prefix : '') . $number . (is_string($suffix) ? $suffix : '');
    }

    private function group(string $digits, \NumberFormatter $formatter): string
    {
        $separator = $formatter->getSymbol(\NumberFormatter::MONETARY_GROUPING_SEPARATOR_SYMBOL);
        $primary = (int) $formatter->getAttribute(\NumberFormatter::GROUPING_SIZE);
        $secondary = (int) $formatter->getAttribute(\NumberFormatter::SECONDARY_GROUPING_SIZE);

        if ($primary < 1 || ! is_string($separator)) {
            return $digits;
        }

        $groups = [substr($digits, -$primary)];
        $rest = substr($digits, 0, -$primary);
        $size = $secondary > 0 ? $secondary : $primary;

        while ($rest !== '') {
            array_unshift($groups, substr($rest, -$size));
            $rest = substr($rest, 0, -$size);
        }

        return implode($separator, $groups);
    }

    private function numberFormatter(): \NumberFormatter
    {
        return new \NumberFormatter($this->market->locale, \NumberFormatter::CURRENCY);
    }
}
