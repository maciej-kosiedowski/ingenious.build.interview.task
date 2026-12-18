<?php

declare(strict_types=1);

namespace Modules\Invoices\Application\SendInvoice;

use Modules\Invoices\Application\Notification\NotificationRelayTrigger;
use Modules\Invoices\Application\Security\AccessDenied;
use Modules\Invoices\Application\Security\InvoiceAccessPolicy;
use Modules\Invoices\Application\Security\InvoiceAction;
use Modules\Invoices\Domain\Exception\ConcurrentInvoiceModification;
use Modules\Invoices\Domain\Exception\InvalidInvoiceData;
use Modules\Invoices\Domain\Exception\InvalidInvoiceStatusTransition;
use Modules\Invoices\Domain\Exception\InvoiceCannotBeSent;
use Modules\Invoices\Domain\Exception\InvoiceNotFound;
use Modules\Invoices\Domain\InvoiceId;
use Modules\Invoices\Domain\InvoiceRepository;
use Psr\Clock\ClockInterface;

/**
 * Use case: move a draft invoice to "sending" and queue the customer notification.
 *
 * The status change and the outbox entry are saved in one transaction, so the notification is never lost
 * and never sent for an invoice that did not change status. Delivery happens asynchronously.
 */
final readonly class SendInvoiceHandler
{
    public function __construct(
        private InvoiceRepository $invoices,
        private InvoiceAccessPolicy $accessPolicy,
        private NotificationRelayTrigger $relayTrigger,
        private ClockInterface $clock,
    ) {}

    /**
     * @throws AccessDenied
     * @throws ConcurrentInvoiceModification
     * @throws InvalidInvoiceData
     * @throws InvalidInvoiceStatusTransition
     * @throws InvoiceCannotBeSent
     * @throws InvoiceNotFound
     */
    public function handle(SendInvoice $command): void
    {
        $invoice = $this->invoices->get(InvoiceId::fromString($command->invoiceId));

        $this->accessPolicy->authorize($command->actor, InvoiceAction::Send, $invoice);

        $invoice->send($this->clock->now());
        $this->invoices->save($invoice);

        $this->relayTrigger->requestRelay();
    }
}
