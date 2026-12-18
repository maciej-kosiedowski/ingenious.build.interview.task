<?php

declare(strict_types=1);

namespace Modules\Invoices\Application\CreateInvoice;

use Modules\Invoices\Application\Security\AccessDenied;
use Modules\Invoices\Application\Security\InvoiceAccessPolicy;
use Modules\Invoices\Application\Security\InvoiceAction;
use Modules\Invoices\Domain\Customer\CustomerId;
use Modules\Invoices\Domain\Customer\CustomerName;
use Modules\Invoices\Domain\Customer\CustomerSnapshot;
use Modules\Invoices\Domain\Customer\EmailAddress;
use Modules\Invoices\Domain\Exception\InvalidInvoiceData;
use Modules\Invoices\Domain\Invoice;
use Modules\Invoices\Domain\InvoiceId;
use Modules\Invoices\Domain\InvoiceRepository;
use Modules\Invoices\Domain\ProductLine\ProductLine;
use Modules\Invoices\Domain\ProductLine\ProductLines;
use Modules\Invoices\Domain\ProductLine\ProductName;
use Modules\Invoices\Domain\ProductLine\Quantity;
use Modules\Invoices\Domain\ProductLine\UnitPrice;
use Money\Currency;
use Psr\Clock\ClockInterface;

/**
 * Use case: create a draft invoice in the currency of the market the application serves.
 */
final readonly class CreateInvoiceHandler
{
    public function __construct(
        private InvoiceRepository $invoices,
        private InvoiceAccessPolicy $accessPolicy,
        private ClockInterface $clock,
        private Currency $currency,
    ) {}

    /**
     * @throws AccessDenied
     * @throws InvalidInvoiceData
     */
    public function handle(CreateInvoice $command): InvoiceId
    {
        $this->accessPolicy->authorize($command->actor, InvoiceAction::Create);

        $customer = new CustomerSnapshot(
            CustomerName::fromString($command->customerName),
            EmailAddress::fromString($command->customerEmail),
            $command->customerId === null ? null : CustomerId::fromString($command->customerId),
        );

        $invoice = Invoice::draft(
            $this->invoices->nextIdentity(),
            $customer,
            $this->currency,
            ProductLines::of($this->currency, $this->productLines($command->productLines)),
            $this->clock->now(),
        );

        $this->invoices->save($invoice);

        return $invoice->id;
    }

    /**
     * @param list<ProductLineInput> $inputs
     *
     * @return list<ProductLine>
     */
    private function productLines(array $inputs): array
    {
        $lines = [];

        foreach ($inputs as $index => $input) {
            $position = $index + 1;
            $lines[] = new ProductLine(
                $position,
                ProductName::fromString($input->name, $position),
                Quantity::of($input->quantity, $position),
                UnitPrice::ofMinorUnits($input->unitPrice, $this->currency, $position),
            );
        }

        return $lines;
    }
}
