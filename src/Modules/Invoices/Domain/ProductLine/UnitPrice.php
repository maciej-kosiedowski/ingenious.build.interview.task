<?php

declare(strict_types=1);

namespace Modules\Invoices\Domain\ProductLine;

use Modules\Invoices\Domain\Exception\InvalidInvoiceData;
use Money\Currency;
use Money\Money;

/**
 * Price of one unit in minor units of the currency (cents for USD): a positive integer up to PHP_INT_MAX.
 */
final readonly class UnitPrice
{
    public const int MIN_MINOR_UNITS = 1;

    public const int MAX_MINOR_UNITS = PHP_INT_MAX;

    private function __construct(
        public Money $money,
    ) {}

    /**
     * @throws InvalidInvoiceData when the amount is lower than one minor unit
     */
    public static function ofMinorUnits(int $amount, Currency $currency, int $position): self
    {
        if ($amount < self::MIN_MINOR_UNITS) {
            throw InvalidInvoiceData::unitPrice($position, sprintf('must be a positive integer, %d given', $amount));
        }

        return new self(new Money($amount, $currency));
    }

    public function minorUnits(): int
    {
        return (int) $this->money->getAmount();
    }
}
