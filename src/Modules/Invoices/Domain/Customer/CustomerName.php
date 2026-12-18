<?php

declare(strict_types=1);

namespace Modules\Invoices\Domain\Customer;

use Modules\Invoices\Domain\Exception\InvalidInvoiceData;

/**
 * Name of the customer as it was at the moment the invoice was saved.
 *
 * Allows letters from any script, combining marks, digits, spaces and the punctuation used in personal
 * and company names. Control characters, symbols and emoji are rejected.
 */
final readonly class CustomerName
{
    public const int MAX_LENGTH = 255;

    public const string PATTERN = "/^(?=.*\\p{L})[\\p{L}\\p{M}\\p{N} .,'’&()\\-\\/]+$/u";

    private function __construct(
        public string $value,
    ) {}

    /**
     * @throws InvalidInvoiceData when the name is empty, too long or contains disallowed characters
     */
    public static function fromString(string $value): self
    {
        $normalized = $value |> trim(...) |> self::normalize(...);

        if ($normalized === '') {
            throw InvalidInvoiceData::customerName('must not be empty');
        }

        if (mb_strlen($normalized) > self::MAX_LENGTH) {
            throw InvalidInvoiceData::customerName(sprintf('must not be longer than %d characters', self::MAX_LENGTH));
        }

        if (preg_match(self::PATTERN, $normalized) !== 1) {
            throw InvalidInvoiceData::customerName('contains characters that are not allowed');
        }

        return new self($normalized);
    }

    private static function normalize(string $value): string
    {
        $normalized = \Normalizer::normalize($value, \Normalizer::FORM_C);

        return is_string($normalized) ? $normalized : $value;
    }
}
