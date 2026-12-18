<?php

declare(strict_types=1);

namespace Modules\Invoices\Infrastructure\Security;

use Modules\Invoices\Application\Security\Actor;
use Modules\Invoices\Application\Security\InvoiceAccessPolicy;
use Modules\Invoices\Application\Security\InvoiceAction;
use Modules\Invoices\Domain\Invoice;

/**
 * Placeholder policy for the scope of this task, which has no authentication.
 *
 * Replace it with an ownership or role based policy once users exist; use cases already call the port.
 */
final readonly class AllowAllInvoiceAccessPolicy implements InvoiceAccessPolicy
{
    #[\Override]
    public function authorize(Actor $actor, InvoiceAction $action, ?Invoice $invoice = null): void {}
}
