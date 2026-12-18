<?php

declare(strict_types=1);

namespace Modules\Invoices\Domain\Exception;

use Modules\Invoices\Domain\InvoiceStatus;

/**
 * A status change that the invoice state machine does not allow.
 */
final class InvalidInvoiceStatusTransition extends InvoiceDomainException
{
    private function __construct(
        public readonly InvoiceStatus $from,
        public readonly InvoiceStatus $to,
    ) {
        parent::__construct(sprintf(
            'An invoice in "%s" status cannot move to "%s" status.',
            $from->value,
            $to->value,
        ));
    }

    public static function between(InvoiceStatus $from, InvoiceStatus $to): self
    {
        return new self($from, $to);
    }
}
