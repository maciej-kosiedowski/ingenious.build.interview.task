<?php

declare(strict_types=1);

namespace Modules\Invoices\Presentation\Http\Resources;

use Modules\Invoices\Application\Money\MoneyFormatter;
use Money\Money;

/**
 * JSON representation of an amount.
 *
 * `amount` is a string of minor units, because totals can exceed both PHP_INT_MAX and the 2^53 integer
 * precision of JavaScript clients.
 */
final readonly class MoneyResource implements \JsonSerializable
{
    public function __construct(
        private Money $money,
        private MoneyFormatter $formatter,
    ) {}

    /**
     * @return array{amount: string, currency: string, formatted: string}
     */
    #[\Override]
    public function jsonSerialize(): array
    {
        return [
            'amount' => $this->money->getAmount(),
            'currency' => $this->money->getCurrency()->getCode(),
            'formatted' => $this->formatter->format($this->money),
        ];
    }
}
