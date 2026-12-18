<?php

declare(strict_types=1);

namespace Modules\Invoices\Application\Security;

/**
 * The access policy refused the action.
 */
final class AccessDenied extends \RuntimeException
{
    public static function to(InvoiceAction $action): self
    {
        return new self(sprintf('You are not allowed to %s this invoice.', $action->value));
    }
}
