<?php

declare(strict_types=1);

namespace Modules\Invoices\Domain;

use Modules\Invoices\Domain\Exception\InvalidInvoiceData;
use Ramsey\Uuid\Uuid;
use Ramsey\Uuid\UuidInterface;

/**
 * Identity of an invoice. New identities are time-ordered UUIDv7 values, so they sort by creation time.
 */
final readonly class InvoiceId implements \Stringable
{
    private function __construct(
        public UuidInterface $uuid,
    ) {}

    #[\Override]
    public function __toString(): string
    {
        return $this->toString();
    }

    public static function fromUuid(UuidInterface $uuid): self
    {
        return new self($uuid);
    }

    /**
     * @throws InvalidInvoiceData when the value is not a valid UUID
     */
    public static function fromString(string $value): self
    {
        if (! Uuid::isValid($value)) {
            throw InvalidInvoiceData::invoiceId($value);
        }

        return new self(Uuid::fromString($value));
    }

    public function equals(self $other): bool
    {
        return $this->uuid->equals($other->uuid);
    }

    public function toString(): string
    {
        return $this->uuid->toString();
    }
}
