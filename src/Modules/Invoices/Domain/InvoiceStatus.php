<?php

declare(strict_types=1);

namespace Modules\Invoices\Domain;

/**
 * States of the invoice lifecycle. Allowed moves between them live in {@see InvoiceStatusMachine}.
 */
enum InvoiceStatus: string
{
    case Draft = 'draft';
    case Sending = 'sending';
    case SentToClient = 'sent-to-client';
}
