<?php

declare(strict_types=1);

namespace Modules\Invoices\Infrastructure\Money;

use Money\Currencies\ISOCurrencies;
use Money\Currency;

/**
 * Market the application serves, derived from the application locale (for example `en_US` gives USD).
 */
final readonly class Market
{
    private function __construct(
        public string $locale,
        public Currency $currency,
    ) {}

    /**
     * @throws \InvalidArgumentException when the locale is empty or malformed, or has no ISO 4217 currency
     */
    public static function fromLocale(string $locale): self
    {
        if (trim($locale) === '') {
            throw new \InvalidArgumentException('The application locale is empty. Set APP_LOCALE, for example "en_US".');
        }

        try {
            $code = new \NumberFormatter($locale, \NumberFormatter::CURRENCY)
                ->getTextAttribute(\NumberFormatter::CURRENCY_CODE);
        } catch (\ValueError $error) {
            throw new \InvalidArgumentException(sprintf('Locale "%s" is not a valid ICU locale.', $locale), 0, $error);
        }

        if (! is_string($code) || $code === '' || $code === 'XXX') {
            throw new \InvalidArgumentException(sprintf(
                'Locale "%s" does not define a currency. Use a locale with a region, for example "en_US".',
                $locale,
            ));
        }

        $currency = new Currency($code);

        if (! new ISOCurrencies()->contains($currency)) {
            throw new \InvalidArgumentException(sprintf('Currency "%s" is not an ISO 4217 currency.', $code));
        }

        return new self($locale, $currency);
    }
}
