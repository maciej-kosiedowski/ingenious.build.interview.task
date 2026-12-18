<?php

declare(strict_types=1);

namespace Modules\Invoices\Domain\Customer;

use Modules\Invoices\Domain\Exception\InvalidInvoiceData;
use Ramsey\Uuid\Uuid;

/**
 * Reference to a customer record owned by another part of the system.
 */
final readonly class CustomerId
{
    private function __construct(
        public string $value,
    ) {}

    /**
     * @throws InvalidInvoiceData when the value is not a valid UUID
     */
    public static function fromString(string $value): self
    {
        if (! Uuid::isValid($value)) {
            throw InvalidInvoiceData::customerId($value);
        }

        return new self(strtolower($value));
    }

    public function equals(self $other): bool
    {
        return $this->value === $other->value;
    }
}
