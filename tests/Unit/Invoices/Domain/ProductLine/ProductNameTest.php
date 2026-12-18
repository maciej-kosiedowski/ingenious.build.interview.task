<?php

declare(strict_types=1);

namespace Tests\Unit\Invoices\Domain\ProductLine;

use Modules\Invoices\Domain\Exception\InvalidInvoiceData;
use Modules\Invoices\Domain\ProductLine\ProductName;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

#[CoversClass(ProductName::class)]
final class ProductNameTest extends TestCase
{
    /**
     * @return iterable<string, array{string}>
     */
    public static function validNames(): iterable
    {
        yield 'plain latin' => ['Consulting hours'];
        yield 'digits only' => ['12345'];
        yield 'punctuation' => ['Widget #3 (blue), 50% off - "premium" edition!'];
        yield 'math symbols' => ['2 + 2 = 4 ≠ 5 × 3 | ~'];
        yield 'currency symbols' => ['Fee $ € £ ¥'];
        yield 'ampersand and quotes are kept for escaping on output' => ['Tom & Jerry "DVD" \'box\''];
        yield 'multibyte letters' => ['Śruba M8 — ocynkowana'];
        yield 'cjk' => ['ネジ'];
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function emptyNames(): iterable
    {
        yield 'empty string' => [''];
        yield 'whitespace only' => [" \t\n "];
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function namesWithinLimit(): iterable
    {
        yield 'ascii' => [str_repeat('x', ProductName::MAX_LENGTH)];
        yield 'two byte characters' => [str_repeat('ł', ProductName::MAX_LENGTH)];
        yield 'three byte characters' => [str_repeat('€', ProductName::MAX_LENGTH)];
        yield 'four byte letters' => [str_repeat("\u{20000}", ProductName::MAX_LENGTH)];
        yield 'decomposed characters composed by nfc' => [str_repeat("e\u{0301}", ProductName::MAX_LENGTH)];
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function namesOverLimit(): iterable
    {
        yield 'ascii' => [str_repeat('x', ProductName::MAX_LENGTH + 1)];
        yield 'two byte characters' => [str_repeat('ł', ProductName::MAX_LENGTH + 1)];
        yield 'three byte characters' => [str_repeat('€', ProductName::MAX_LENGTH + 1)];
        yield 'four byte letters' => [str_repeat("\u{20000}", ProductName::MAX_LENGTH + 1)];
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function disallowedNames(): iterable
    {
        yield 'html markup' => ['<script>alert("x")</script>'];
        yield 'greater than sign' => ['Cable > 2 m'];
        yield 'emoji' => ['Widget 😀'];
        yield 'trademark symbol' => ['Widget™'];
        yield 'copyright symbol' => ['© Widget'];
        yield 'caret modifier symbol' => ['Widget^2'];
        yield 'backtick modifier symbol' => ['`Widget`'];
        yield 'inner tab' => ["Widget\tBlue"];
        yield 'inner newline' => ["Widget\nBlue"];
        yield 'null byte' => ["Widget\0Blue"];
        yield 'escape control character' => ["Widget\e[31m"];
        yield 'zero width space' => ["Wid\u{200B}get"];
        yield 'byte order mark' => ["\u{FEFF}Widget"];
        yield 'right to left override' => ["Widget\u{202E}eulb"];
        yield 'non breaking space' => ["Widget\u{00A0}Blue"];
        yield 'invalid utf-8' => ["Widget\xC3\x28"];
    }

    #[Test]
    #[DataProvider('validNames')]
    public function itAcceptsNamesMatchingThePattern(string $name): void
    {
        $this->assertSame($name, ProductName::fromString($name, 1)->value);
    }

    #[Test]
    public function itTrimsSurroundingWhitespace(): void
    {
        $this->assertSame('Widget', ProductName::fromString("\t Widget \n", 1)->value);
    }

    #[Test]
    public function itNormalizesToNfc(): void
    {
        $this->assertSame("Caf\u{00E9}", ProductName::fromString("Cafe\u{0301}", 1)->value);
    }

    #[Test]
    #[DataProvider('emptyNames')]
    public function itRejectsEmptyNames(string $name): void
    {
        $this->expectExceptionObject(InvalidInvoiceData::productName(3, 'must not be empty'));

        ProductName::fromString($name, 3);
    }

    #[Test]
    #[DataProvider('namesWithinLimit')]
    public function itAcceptsNamesOfMaximumLength(string $name): void
    {
        $this->assertSame(ProductName::MAX_LENGTH, mb_strlen(ProductName::fromString($name, 1)->value));
    }

    #[Test]
    #[DataProvider('namesOverLimit')]
    public function itRejectsNamesLongerThanMaximumLength(string $name): void
    {
        $this->expectExceptionObject(InvalidInvoiceData::productName(1, 'must not be longer than 255 characters'));

        ProductName::fromString($name, 1);
    }

    #[Test]
    #[DataProvider('disallowedNames')]
    public function itRejectsCharactersOutsideThePattern(string $name): void
    {
        try {
            ProductName::fromString($name, 2);
            $this->fail('Expected InvalidInvoiceData.');
        } catch (InvalidInvoiceData $exception) {
            $this->assertSame('product_lines.1.product_name', $exception->field);
            $this->assertSame('Product name contains characters that are not allowed.', $exception->getMessage());
        }
    }
}
