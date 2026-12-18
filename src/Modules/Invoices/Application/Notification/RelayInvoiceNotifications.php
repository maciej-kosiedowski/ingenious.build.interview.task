<?php

declare(strict_types=1);

namespace Modules\Invoices\Application\Notification;

use Modules\Invoices\Application\Money\MoneyFormatter;
use Modules\Invoices\Domain\Invoice;
use Modules\Invoices\Domain\InvoiceRepository;
use Modules\Invoices\Domain\InvoiceStatus;
use Psr\Clock\ClockInterface;
use Psr\Log\LoggerInterface;

/**
 * Delivers pending outbox entries to the notification provider (at-least-once).
 *
 * Entries are claimed one at a time, so the lease covers a single delivery and a slow provider cannot let the
 * lease of a waiting entry expire while this worker still holds it. Any error while loading or sending counts
 * as a failed attempt. A failed attempt is retried with exponential backoff. After MAX_ATTEMPTS the entry is marked failed and
 * logged as an error; `invoices:notifications:retry-failed` moves it back to pending.
 */
final readonly class RelayInvoiceNotifications
{
    public const int MAX_ATTEMPTS = 5;

    public const int LEASE_SECONDS = 300;

    public const int BATCH_SIZE = 50;

    public function __construct(
        private NotificationOutbox $outbox,
        private InvoiceRepository $invoices,
        private InvoiceNotifier $notifier,
        private MoneyFormatter $moneyFormatter,
        private ClockInterface $clock,
        private LoggerInterface $logger,
    ) {}

    public function relay(int $limit = self::BATCH_SIZE): RelayResult
    {
        $result = new RelayResult();

        for ($delivered = 0; $delivered < $limit; ++$delivered) {
            $claimed = $this->outbox->claimDue($this->clock->now(), 1, self::LEASE_SECONDS);

            if ($claimed === []) {
                break;
            }

            foreach ($claimed as $pending) {
                $result = $this->deliver($pending, $result);
            }
        }

        return $result;
    }

    private function deliver(PendingNotification $pending, RelayResult $result): RelayResult
    {
        try {
            $invoice = $this->invoices->find($pending->invoiceId);

            if ($invoice instanceof Invoice && $invoice->status === InvoiceStatus::Sending) {
                $this->notifier->send($this->compose($pending, $invoice));
            }
        } catch (\Throwable $exception) {
            return $this->handleFailure($pending, $exception, $result);
        }

        if (!$invoice instanceof Invoice) {
            $this->outbox->markFailed($pending->notificationId, 'Invoice no longer exists.', $this->clock->now());
            $this->logger->error('Invoice notification dropped: invoice not found.', $this->context($pending));

            return $result->withFailed();
        }

        $this->outbox->markDispatched($pending->notificationId, $this->clock->now());

        return $result->withDispatched();
    }

    private function handleFailure(PendingNotification $pending, \Throwable $exception, RelayResult $result): RelayResult
    {
        $error = $exception::class . ': ' . $exception->getMessage();

        if ($pending->attempts >= self::MAX_ATTEMPTS) {
            $this->outbox->markFailed($pending->notificationId, $error, $this->clock->now());
            $this->logger->error('Invoice notification failed permanently.', $this->context($pending, $error));

            return $result->withFailed();
        }

        $this->outbox->scheduleRetry($pending->notificationId, $error, $this->retryAt($pending->attempts));
        $this->logger->warning('Invoice notification failed, retry scheduled.', $this->context($pending, $error));

        return $result->withRetried();
    }

    private function retryAt(int $attempts): \DateTimeImmutable
    {
        $delayInSeconds = 60 * 2 ** ($attempts - 1);

        return $this->clock->now()->add(new \DateInterval(sprintf('PT%dS', $delayInSeconds)));
    }

    private function compose(PendingNotification $pending, Invoice $invoice): InvoiceNotification
    {
        return new InvoiceNotification(
            $pending->notificationId,
            $invoice->customer->email->value,
            sprintf('Invoice %s', $invoice->id->toString()),
            sprintf(
                "Hello %s,\n\nyour invoice %s for %s is ready.\n",
                $invoice->customer->name->value,
                $invoice->id->toString(),
                $this->moneyFormatter->format($invoice->total),
            ),
        );
    }

    /**
     * @return array<string, int|string>
     */
    private function context(PendingNotification $pending, ?string $error = null): array
    {
        $context = [
            'notification_id' => $pending->notificationId,
            'invoice_id' => $pending->invoiceId->toString(),
            'attempts' => $pending->attempts,
        ];

        return $error === null ? $context : [...$context, 'error' => $error];
    }
}
