<?php

declare(strict_types=1);

namespace Tests\Unit\Invoices\Fixture;

use Modules\Invoices\Domain\Customer\CustomerId;
use Modules\Invoices\Domain\Customer\CustomerName;
use Modules\Invoices\Domain\Customer\CustomerSnapshot;
use Modules\Invoices\Domain\Customer\EmailAddress;
use Modules\Invoices\Domain\Invoice;
use Modules\Invoices\Domain\InvoiceId;
use Modules\Invoices\Domain\InvoiceStatus;
use Modules\Invoices\Domain\ProductLine\ProductLine;
use Modules\Invoices\Domain\ProductLine\ProductLines;
use Modules\Invoices\Domain\ProductLine\ProductName;
use Modules\Invoices\Domain\ProductLine\Quantity;
use Modules\Invoices\Domain\ProductLine\UnitPrice;
use Money\Currency;
use Ramsey\Uuid\Uuid;

final class InvoiceMother
{
    public const string CUSTOMER_NAME = 'Jane Doe';

    public const string CUSTOMER_EMAIL = 'jane.doe@example.com';

    public const string CUSTOMER_ID = '0193e4a0-7b1c-7c3d-9e8f-123456789abc';

    public static function usd(): Currency
    {
        return new Currency('USD');
    }

    public static function newId(): InvoiceId
    {
        return InvoiceId::fromUuid(Uuid::uuid7());
    }

    public static function customer(): CustomerSnapshot
    {
        return new CustomerSnapshot(
            CustomerName::fromString(self::CUSTOMER_NAME),
            EmailAddress::fromString(self::CUSTOMER_EMAIL),
            CustomerId::fromString(self::CUSTOMER_ID),
        );
    }

    public static function line(int $position, int $quantity = 2, int $unitPrice = 1_250, ?Currency $currency = null): ProductLine
    {
        return new ProductLine(
            $position,
            ProductName::fromString('Product ' . $position, $position),
            Quantity::of($quantity, $position),
            UnitPrice::ofMinorUnits($unitPrice, $currency ?? self::usd(), $position),
        );
    }

    public static function lines(int $count = 2): ProductLines
    {
        return ProductLines::of(
            self::usd(),
            array_map(static fn(int $position): ProductLine => self::line($position), $count > 0 ? range(1, $count) : []),
        );
    }

    public static function draft(
        ?ProductLines $lines = null,
        ?InvoiceId $id = null,
        ?\DateTimeImmutable $now = null,
    ): Invoice {
        return Invoice::draft(
            $id ?? self::newId(),
            self::customer(),
            self::usd(),
            $lines ?? self::lines(),
            $now ?? new \DateTimeImmutable('2026-12-01 09:00:00'),
        );
    }

    public static function withStatus(InvoiceStatus $status, ?ProductLines $lines = null, ?InvoiceId $id = null): Invoice
    {
        return Invoice::reconstitute(
            $id ?? self::newId(),
            self::customer(),
            self::usd(),
            $lines ?? self::lines(),
            $status,
            new \DateTimeImmutable('2026-12-01 09:00:00'),
            new \DateTimeImmutable('2026-12-01 09:30:00'),
            1,
        );
    }
}
