<?php

declare(strict_types=1);

namespace Tests\Unit\Invoices\Domain\Customer;

use Modules\Invoices\Domain\Customer\CustomerName;
use Modules\Invoices\Domain\Exception\InvalidInvoiceData;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

#[CoversClass(CustomerName::class)]
final class CustomerNameTest extends TestCase
{
    /**
     * @return iterable<string, array{string}>
     */
    public static function validNames(): iterable
    {
        yield 'plain latin' => ['Jane Doe'];
        yield 'single letter' => ['J'];
        yield 'polish diacritics' => ['Zażółć Gęślą Jaźń'];
        yield 'cyrillic' => ['Иван Петров'];
        yield 'japanese' => ['山田太郎'];
        yield 'apostrophe and ampersand' => ["O'Brien & Sons"];
        yield 'typographic apostrophe' => ['D’Angelo'];
        yield 'company punctuation' => ['Acme, Inc. (Europe) - Sales/Ops'];
        yield 'digits next to a letter' => ['Studio 54'];
        yield 'superscript and fraction digits' => ['Unit ²½'];
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function emptyNames(): iterable
    {
        yield 'empty string' => [''];
        yield 'spaces only' => ['     '];
        yield 'whitespace mix' => [" \t\n\r\0\x0B"];
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function namesWithinLimit(): iterable
    {
        yield 'ascii' => [str_repeat('a', CustomerName::MAX_LENGTH)];
        yield 'two byte characters' => [str_repeat('ż', CustomerName::MAX_LENGTH)];
        yield 'three byte characters' => [str_repeat('山', CustomerName::MAX_LENGTH)];
        yield 'decomposed characters composed by nfc' => [str_repeat("a\u{030A}", CustomerName::MAX_LENGTH)];
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function namesOverLimit(): iterable
    {
        yield 'ascii' => [str_repeat('a', CustomerName::MAX_LENGTH + 1)];
        yield 'two byte characters' => [str_repeat('ż', CustomerName::MAX_LENGTH + 1)];
        yield 'three byte characters' => [str_repeat('山', CustomerName::MAX_LENGTH + 1)];
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function disallowedNames(): iterable
    {
        yield 'digits only' => ['12345'];
        yield 'punctuation only' => ['.-,'];
        yield 'html tag' => ['<script>alert(1)</script>'];
        yield 'less than sign' => ['Jane < Doe'];
        yield 'quote' => ['Jane "JD" Doe'];
        yield 'semicolon' => ['Jane; DROP TABLE invoices'];
        yield 'at sign' => ['jane@example'];
        yield 'emoji' => ['Jane 😀'];
        yield 'trademark symbol' => ['Acme™'];
        yield 'inner tab' => ["Jane\tDoe"];
        yield 'inner newline' => ["Jane\nDoe"];
        yield 'bell control character' => ["Jane\u{0007}Doe"];
        yield 'zero width space' => ["Jane\u{200B}Doe"];
        yield 'right to left override' => ["Jane\u{202E}Doe"];
        yield 'non breaking space' => ["Jane\u{00A0}Doe"];
        yield 'underscore' => ['Jane_Doe'];
        yield 'invalid utf-8' => ["Jane\xFFDoe"];
    }

    #[Test]
    #[DataProvider('validNames')]
    public function itAcceptsNamesMatchingThePattern(string $name): void
    {
        $this->assertSame($name, CustomerName::fromString($name)->value);
    }

    #[Test]
    public function itTrimsSurroundingWhitespace(): void
    {
        $this->assertSame('Jane Doe', CustomerName::fromString("  \t Jane Doe \n ")->value);
    }

    #[Test]
    public function itNormalizesToNfc(): void
    {
        $this->assertSame("\u{00C5}sa", CustomerName::fromString("A\u{030A}sa")->value);
    }

    #[Test]
    #[DataProvider('emptyNames')]
    public function itRejectsEmptyNames(string $name): void
    {
        $this->expectExceptionObject(InvalidInvoiceData::customerName('must not be empty'));

        CustomerName::fromString($name);
    }

    #[Test]
    #[DataProvider('namesWithinLimit')]
    public function itAcceptsNamesOfMaximumLength(string $name): void
    {
        $this->assertSame(CustomerName::MAX_LENGTH, mb_strlen(CustomerName::fromString($name)->value));
    }

    #[Test]
    #[DataProvider('namesOverLimit')]
    public function itRejectsNamesLongerThanMaximumLength(string $name): void
    {
        $this->expectExceptionObject(InvalidInvoiceData::customerName('must not be longer than 255 characters'));

        CustomerName::fromString($name);
    }

    #[Test]
    #[DataProvider('disallowedNames')]
    public function itRejectsCharactersOutsideThePattern(string $name): void
    {
        try {
            CustomerName::fromString($name);
            $this->fail('Expected InvalidInvoiceData.');
        } catch (InvalidInvoiceData $exception) {
            $this->assertSame('customer_name', $exception->field);
            $this->assertSame('Customer name contains characters that are not allowed.', $exception->getMessage());
        }
    }
}
