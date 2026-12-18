<?php

declare(strict_types=1);

namespace Modules\Invoices\Domain\Exception;

/**
 * Input that breaks an invariant of an invoice value object.
 */
final class InvalidInvoiceData extends InvoiceDomainException
{
    private function __construct(
        public readonly string $field,
        string $message,
    ) {
        parent::__construct($message);
    }

    public static function invoiceId(string $value): self
    {
        return new self('id', sprintf('"%s" is not a valid invoice identifier.', $value));
    }

    public static function customerId(string $value): self
    {
        return new self('customer_id', sprintf('"%s" is not a valid customer identifier.', $value));
    }

    public static function customerName(string $reason): self
    {
        return new self('customer_name', 'Customer name ' . $reason . '.');
    }

    public static function customerEmail(string $reason): self
    {
        return new self('customer_email', 'Customer email ' . $reason . '.');
    }

    public static function productName(int $position, string $reason): self
    {
        return new self(self::lineField($position, 'product_name'), 'Product name ' . $reason . '.');
    }

    public static function quantity(int $position, int $value): self
    {
        return new self(
            self::lineField($position, 'quantity'),
            sprintf('Quantity must be a positive integer, %d given.', $value),
        );
    }

    public static function unitPrice(int $position, string $reason): self
    {
        return new self(self::lineField($position, 'unit_price'), 'Unit price ' . $reason . '.');
    }

    public static function linePosition(int $value): self
    {
        return new self('product_lines', sprintf('Line position must be a positive integer, %d given.', $value));
    }

    public static function productLines(string $reason): self
    {
        return new self('product_lines', 'Product lines ' . $reason . '.');
    }

    public static function currency(string $expected, string $given): self
    {
        return new self(
            'product_lines',
            sprintf('All amounts must use the invoice currency %s, %s given.', $expected, $given),
        );
    }

    private static function lineField(int $position, string $field): string
    {
        return sprintf('product_lines.%d.%s', $position - 1, $field);
    }
}
