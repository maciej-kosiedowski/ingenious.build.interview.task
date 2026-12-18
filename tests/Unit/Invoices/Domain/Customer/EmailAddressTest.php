<?php

declare(strict_types=1);

namespace Tests\Unit\Invoices\Domain\Customer;

use Modules\Invoices\Domain\Customer\EmailAddress;
use Modules\Invoices\Domain\Exception\InvalidInvoiceData;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

#[CoversClass(EmailAddress::class)]
final class EmailAddressTest extends TestCase
{
    /**
     * @return iterable<string, array{string}>
     */
    public static function validAddresses(): iterable
    {
        yield 'simple' => ['jane@example.com'];
        yield 'plus tag' => ['jane+invoices@example.com'];
        yield 'subdomain' => ['billing@eu.example.co.uk'];
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function emptyAddresses(): iterable
    {
        yield 'empty string' => [''];
        yield 'whitespace only' => ["  \t "];
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function invalidAddresses(): iterable
    {
        yield 'missing at sign' => ['jane.example.com'];
        yield 'missing domain' => ['jane@'];
        yield 'missing local part' => ['@example.com'];
        yield 'two at signs' => ['jane@doe@example.com'];
        yield 'inner space' => ['jane doe@example.com'];
        yield 'header injection' => ["jane@example.com\r\nBcc: evil@example.com"];
        yield 'html' => ['<jane@example.com>'];
    }

    private static function addressOfLength(int $length): string
    {
        $address = str_repeat('a', 64) . '@' . str_repeat('b', 63) . '.' . str_repeat('c', 63) . '.';

        return $address . str_repeat('d', $length - strlen($address) - 4) . '.com';
    }

    #[Test]
    #[DataProvider('validAddresses')]
    public function itAcceptsValidAddresses(string $address): void
    {
        $this->assertSame($address, EmailAddress::fromString($address)->value);
    }

    #[Test]
    public function itTrimsSurroundingWhitespace(): void
    {
        $this->assertSame('jane@example.com', EmailAddress::fromString("  jane@example.com\n")->value);
    }

    #[Test]
    public function itAcceptsAnAddressOfMaximumLength(): void
    {
        $address = self::addressOfLength(EmailAddress::MAX_LENGTH);

        $this->assertSame(EmailAddress::MAX_LENGTH, strlen(EmailAddress::fromString($address)->value));
    }

    #[Test]
    public function itRejectsAnAddressLongerThanMaximumLength(): void
    {
        $this->expectExceptionObject(InvalidInvoiceData::customerEmail('must not be longer than 254 characters'));

        EmailAddress::fromString(self::addressOfLength(EmailAddress::MAX_LENGTH + 1));
    }

    #[Test]
    #[DataProvider('emptyAddresses')]
    public function itRejectsEmptyAddresses(string $address): void
    {
        $this->expectExceptionObject(InvalidInvoiceData::customerEmail('must not be empty'));

        EmailAddress::fromString($address);
    }

    #[Test]
    #[DataProvider('invalidAddresses')]
    public function itRejectsInvalidAddresses(string $address): void
    {
        try {
            EmailAddress::fromString($address);
            $this->fail('Expected InvalidInvoiceData.');
        } catch (InvalidInvoiceData $exception) {
            $this->assertSame('customer_email', $exception->field);
            $this->assertSame('Customer email is not a valid e-mail address.', $exception->getMessage());
        }
    }
}
