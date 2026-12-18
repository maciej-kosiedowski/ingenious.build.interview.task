<?php

declare(strict_types=1);

namespace Modules\Invoices\Application\Money;

use Money\Money;

/**
 * Port that formats an amount for people, following the conventions of the market the application serves.
 */
interface MoneyFormatter
{
    public function format(Money $money): string;
}
