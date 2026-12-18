<?php

declare(strict_types=1);

namespace Tests\Unit\Invoices\Fake;

use Modules\Invoices\Domain\Event\InvoiceSendRequested;
use Modules\Invoices\Domain\Exception\ConcurrentInvoiceModification;
use Modules\Invoices\Domain\Exception\InvoiceNotFound;
use Modules\Invoices\Domain\Invoice;
use Modules\Invoices\Domain\InvoiceId;
use Modules\Invoices\Domain\InvoiceRepository;
use Ramsey\Uuid\Uuid;

final class InMemoryInvoiceRepository implements InvoiceRepository
{
    public int $saves = 0;

    /**
     * @var array<string, Invoice>
     */
    private array $invoices = [];

    /**
     * @var list<\Closure(Invoice): void>
     */
    private array $beforeSave = [];

    private ?\Throwable $findFailure = null;

    public function __construct(
        private readonly ?InMemoryNotificationOutbox $outbox = null,
    ) {}

    private static function copy(Invoice $invoice, int $version): Invoice
    {
        return Invoice::reconstitute(
            $invoice->id,
            $invoice->customer,
            $invoice->currency,
            $invoice->productLines,
            $invoice->status,
            $invoice->createdAt,
            $invoice->updatedAt,
            $version,
        );
    }

    #[\Override]
    public function nextIdentity(): InvoiceId
    {
        return InvoiceId::fromUuid(Uuid::uuid7());
    }

    #[\Override]
    public function get(InvoiceId $id): Invoice
    {
        return $this->find($id) ?? throw InvoiceNotFound::withId($id);
    }

    #[\Override]
    public function find(InvoiceId $id): ?Invoice
    {
        if ($this->findFailure instanceof \Throwable) {
            throw $this->findFailure;
        }

        $stored = $this->invoices[$id->toString()] ?? null;

        return $stored === null ? null : self::copy($stored, $stored->version);
    }

    #[\Override]
    public function save(Invoice $invoice): void
    {
        $hook = array_shift($this->beforeSave);

        if ($hook !== null) {
            $hook($invoice);
        }

        $key = $invoice->id->toString();
        $stored = $this->invoices[$key] ?? null;

        if ($invoice->isNew() ? $stored !== null : $stored?->version !== $invoice->version) {
            throw ConcurrentInvoiceModification::of($invoice->id, $invoice->version);
        }

        $this->invoices[$key] = self::copy($invoice, $invoice->version + 1);
        $this->saves++;

        foreach ($invoice->releaseEvents() as $event) {
            if ($event instanceof InvoiceSendRequested) {
                $this->outbox?->append($event);
            }
        }
    }

    public function add(Invoice $invoice): void
    {
        $this->invoices[$invoice->id->toString()] = self::copy($invoice, max(1, $invoice->version));
    }

    public function failOnFind(\Throwable $failure): void
    {
        $this->findFailure = $failure;
    }

    /**
     * @param \Closure(Invoice): void $hook
     */
    public function beforeNextSave(\Closure $hook): void
    {
        $this->beforeSave[] = $hook;
    }

    public function touch(InvoiceId $id): void
    {
        $stored = $this->invoices[$id->toString()] ?? throw InvoiceNotFound::withId($id);
        $this->invoices[$id->toString()] = self::copy($stored, $stored->version + 1);
    }
}
