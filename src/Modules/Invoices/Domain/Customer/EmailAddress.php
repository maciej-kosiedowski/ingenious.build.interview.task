<?php

declare(strict_types=1);

namespace Modules\Invoices\Domain\Customer;

use Modules\Invoices\Domain\Exception\InvalidInvoiceData;

/**
 * E-mail address the invoice is sent to, as it was at the moment the invoice was saved.
 */
final readonly class EmailAddress
{
    public const int MAX_LENGTH = 254;

    private function __construct(
        public string $value,
    ) {}

    /**
     * @throws InvalidInvoiceData when the address is empty, too long or not a valid address
     */
    public static function fromString(string $value): self
    {
        $trimmed = trim($value);

        if ($trimmed === '') {
            throw InvalidInvoiceData::customerEmail('must not be empty');
        }

        if (strlen($trimmed) > self::MAX_LENGTH) {
            throw InvalidInvoiceData::customerEmail(sprintf('must not be longer than %d characters', self::MAX_LENGTH));
        }

        if (filter_var($trimmed, FILTER_VALIDATE_EMAIL) === false) {
            throw InvalidInvoiceData::customerEmail('is not a valid e-mail address');
        }

        return new self($trimmed);
    }
}
