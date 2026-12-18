<?php

declare(strict_types=1);

namespace Modules\Invoices\Application\Security;

use Modules\Invoices\Domain\Invoice;

/**
 * Port that decides whether an actor may perform an action on an invoice.
 *
 * Use cases call it after loading the aggregate, so a policy can check ownership.
 */
interface InvoiceAccessPolicy
{
    /**
     * @throws AccessDenied
     */
    public function authorize(Actor $actor, InvoiceAction $action, ?Invoice $invoice = null): void;
}
