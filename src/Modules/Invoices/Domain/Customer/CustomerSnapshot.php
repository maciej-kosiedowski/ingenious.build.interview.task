<?php

declare(strict_types=1);

namespace Modules\Invoices\Domain\Customer;

/**
 * Customer data copied into the invoice when it is saved.
 *
 * An issued invoice is a legal document, so later changes to the customer record must not change it.
 * The optional reference keeps the link to the live customer record for reporting.
 */
final readonly class CustomerSnapshot
{
    public function __construct(
        public CustomerName $name,
        public EmailAddress $email,
        public ?CustomerId $reference = null,
    ) {}
}
