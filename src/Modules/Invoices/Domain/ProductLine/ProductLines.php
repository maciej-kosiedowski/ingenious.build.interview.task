<?php

declare(strict_types=1);

namespace Modules\Invoices\Domain\ProductLine;

use Modules\Invoices\Domain\Exception\InvalidInvoiceData;
use Money\Currency;
use Money\Money;

/**
 * Ordered product lines of one invoice. Positions are consecutive and start at 1.
 *
 * @implements \IteratorAggregate<int, ProductLine>
 */
final readonly class ProductLines implements \Countable, \IteratorAggregate
{
    public const int MAX_LINES = 100;

    /**
     * @param list<ProductLine> $lines
     */
    private function __construct(
        private array $lines,
        public Money $total,
    ) {}

    public static function empty(Currency $currency): self
    {
        return new self([], new Money(0, $currency));
    }

    /**
     * @param list<ProductLine> $lines
     *
     * @throws InvalidInvoiceData when there are too many lines, positions are not consecutive or currencies differ
     */
    public static function of(Currency $currency, array $lines): self
    {
        if (count($lines) > self::MAX_LINES) {
            throw InvalidInvoiceData::productLines(sprintf('must not contain more than %d lines', self::MAX_LINES));
        }

        $total = new Money(0, $currency);

        foreach ($lines as $index => $line) {
            if ($line->position !== $index + 1) {
                throw InvalidInvoiceData::productLines('must have consecutive positions starting at 1');
            }

            if (! $line->unitPrice->money->getCurrency()->equals($currency)) {
                throw InvalidInvoiceData::currency(
                    $currency->getCode(),
                    $line->unitPrice->money->getCurrency()->getCode(),
                );
            }

            $total = $total->add($line->total);
        }

        return new self($lines, $total);
    }

    public function isEmpty(): bool
    {
        return $this->lines === [];
    }

    /**
     * @return list<ProductLine>
     */
    public function toList(): array
    {
        return $this->lines;
    }

    #[\Override]
    public function count(): int
    {
        return count($this->lines);
    }

    /**
     * @return \Traversable<int, ProductLine>
     */
    #[\Override]
    public function getIterator(): \Traversable
    {
        return new \ArrayIterator($this->lines);
    }
}
