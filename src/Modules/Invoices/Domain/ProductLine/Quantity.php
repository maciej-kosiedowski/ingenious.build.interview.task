<?php

declare(strict_types=1);

namespace Modules\Invoices\Domain\ProductLine;

use Modules\Invoices\Domain\Exception\InvalidInvoiceData;

/**
 * Number of units on an invoice line: a positive integer up to PHP_INT_MAX.
 */
final readonly class Quantity
{
    public const int MIN = 1;

    public const int MAX = PHP_INT_MAX;

    private function __construct(
        public int $value,
    ) {}

    /**
     * @throws InvalidInvoiceData when the value is lower than one
     */
    public static function of(int $value, int $position): self
    {
        if ($value < self::MIN) {
            throw InvalidInvoiceData::quantity($position, $value);
        }

        return new self($value);
    }
}
