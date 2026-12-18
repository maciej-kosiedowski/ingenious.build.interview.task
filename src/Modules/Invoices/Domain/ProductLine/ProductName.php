<?php

declare(strict_types=1);

namespace Modules\Invoices\Domain\ProductLine;

use Modules\Invoices\Domain\Exception\InvalidInvoiceData;

/**
 * Name of the product on an invoice line.
 *
 * Allows letters, combining marks, digits, punctuation, math and currency symbols and plain spaces, except the
 * HTML brackets `<` and `>`.
 * Control and invisible characters, other symbols and emoji are rejected, so the name renders the same in
 * JSON, e-mail and PDF.
 */
final readonly class ProductName
{
    public const int MAX_LENGTH = 255;

    public const string PATTERN = '/^(?!.*[<>])[\p{L}\p{M}\p{N}\p{P}\p{Sm}\p{Sc} ]+$/u';

    private function __construct(
        public string $value,
    ) {}

    /**
     * @throws InvalidInvoiceData when the name is empty, too long or contains disallowed characters
     */
    public static function fromString(string $value, int $position): self
    {
        $normalized = $value |> trim(...) |> self::normalize(...);

        if ($normalized === '') {
            throw InvalidInvoiceData::productName($position, 'must not be empty');
        }

        if (mb_strlen($normalized) > self::MAX_LENGTH) {
            throw InvalidInvoiceData::productName(
                $position,
                sprintf('must not be longer than %d characters', self::MAX_LENGTH),
            );
        }

        if (preg_match(self::PATTERN, $normalized) !== 1) {
            throw InvalidInvoiceData::productName($position, 'contains characters that are not allowed');
        }

        return new self($normalized);
    }

    private static function normalize(string $value): string
    {
        $normalized = \Normalizer::normalize($value, \Normalizer::FORM_C);

        return is_string($normalized) ? $normalized : $value;
    }
}
