<?php

declare(strict_types=1);

namespace Modules\Invoices\Application\MarkInvoiceAsSentToClient;

use Modules\Invoices\Application\Notification\NotificationOutbox;
use Modules\Invoices\Domain\Exception\ConcurrentInvoiceModification;
use Modules\Invoices\Domain\Invoice;
use Modules\Invoices\Domain\InvoiceId;
use Modules\Invoices\Domain\InvoiceRepository;
use Modules\Invoices\Domain\InvoiceStatus;
use Psr\Clock\ClockInterface;
use Psr\Log\LoggerInterface;

/**
 * Use case: confirm delivery of an invoice notification (sending -> sent-to-client).
 *
 * Idempotent, because providers deliver webhooks at least once and sometimes in parallel:
 * - unknown notification ids are ignored (the webhook is shared by all modules),
 * - an invoice that is already sent-to-client is left as it is,
 * - a concurrent update of the same invoice is retried once from a fresh copy.
 */
final readonly class MarkInvoiceAsSentToClientHandler
{
    private const int MAX_ATTEMPTS = 2;

    public function __construct(
        private NotificationOutbox $outbox,
        private InvoiceRepository $invoices,
        private ClockInterface $clock,
        private LoggerInterface $logger,
    ) {}

    /**
     * @throws ConcurrentInvoiceModification when the invoice keeps changing during both attempts
     */
    public function handle(MarkInvoiceAsSentToClient $command): void
    {
        $invoiceId = $this->outbox->findInvoiceId($command->notificationId);

        if (!$invoiceId instanceof InvoiceId) {
            return;
        }

        $this->outbox->markDispatched($command->notificationId, $this->clock->now());

        for ($attempt = 1; ; $attempt++) {
            try {
                $this->confirm($invoiceId, $command->notificationId);

                return;
            } catch (ConcurrentInvoiceModification $exception) {
                if ($attempt >= self::MAX_ATTEMPTS) {
                    throw $exception;
                }
            }
        }
    }

    private function confirm(InvoiceId $invoiceId, string $notificationId): void
    {
        $invoice = $this->invoices->find($invoiceId);

        if (!$invoice instanceof Invoice || $invoice->status === InvoiceStatus::SentToClient) {
            return;
        }

        if ($invoice->status === InvoiceStatus::Draft) {
            $this->logger->warning('Delivery reported for an invoice in draft status; ignored.', [
                'invoice_id' => $invoiceId->toString(),
                'notification_id' => $notificationId,
            ]);

            return;
        }

        $invoice->markAsSentToClient($this->clock->now());
        $this->invoices->save($invoice);
    }
}
