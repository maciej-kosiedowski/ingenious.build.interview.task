<?php

declare(strict_types=1);

namespace Tests\Unit\Invoices\Fake;

use Modules\Invoices\Application\Money\MoneyFormatter;
use Money\Money;

final class FakeMoneyFormatter implements MoneyFormatter
{
    #[\Override]
    public function format(Money $money): string
    {
        return $money->getCurrency()->getCode() . ' ' . $money->getAmount();
    }
}
