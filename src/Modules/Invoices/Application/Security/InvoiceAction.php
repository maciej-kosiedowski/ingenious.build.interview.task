<?php

declare(strict_types=1);

namespace Modules\Invoices\Application\Security;

/**
 * Operations on invoices that an access policy decides about.
 */
enum InvoiceAction: string
{
    case Create = 'create';
    case View = 'view';
    case Send = 'send';
}
