<?php

declare(strict_types=1);

namespace Modules\Invoices\Infrastructure\Persistence;

use Illuminate\Contracts\Events\Dispatcher;
use Illuminate\Database\ConnectionInterface;
use Illuminate\Database\Query\Builder;
use Modules\Invoices\Domain\Customer\CustomerId;
use Modules\Invoices\Domain\Customer\CustomerName;
use Modules\Invoices\Domain\Customer\CustomerSnapshot;
use Modules\Invoices\Domain\Customer\EmailAddress;
use Modules\Invoices\Domain\Event\InvoiceSendRequested;
use Modules\Invoices\Domain\Exception\ConcurrentInvoiceModification;
use Modules\Invoices\Domain\Exception\InvoiceNotFound;
use Modules\Invoices\Domain\Invoice;
use Modules\Invoices\Domain\InvoiceId;
use Modules\Invoices\Domain\InvoiceRepository;
use Modules\Invoices\Domain\InvoiceStatus;
use Modules\Invoices\Domain\ProductLine\ProductLine;
use Modules\Invoices\Domain\ProductLine\ProductLines;
use Modules\Invoices\Domain\ProductLine\ProductName;
use Modules\Invoices\Domain\ProductLine\Quantity;
use Modules\Invoices\Domain\ProductLine\UnitPrice;
use Money\Currency;
use Ramsey\Uuid\Uuid;

/**
 * Data mapper between the invoice aggregate and the `invoices` and `invoice_product_lines` tables.
 *
 * Uses the query builder instead of Eloquent, so the domain model stays free of persistence concerns.
 * Updates use optimistic locking on the `version` column.
 *
 * Recorded domain events are handled in two ways. `InvoiceSendRequested` goes to the transactional outbox in the
 * same transaction, because the e-mail must not be lost. Every event is then published in process after the
 * commit, for listeners inside this module. Other modules must not listen to them: they get `Api` events.
 */
final readonly class DatabaseInvoiceRepository implements InvoiceRepository
{
    public const string INVOICES = 'invoices';

    public const string PRODUCT_LINES = 'invoice_product_lines';

    public function __construct(
        private ConnectionInterface $db,
        private DatabaseNotificationOutbox $outbox,
        private Dispatcher $events,
    ) {}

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
        $row = $this->invoices()->where('id', $id->toString())->first();

        return $row === null ? null : $this->map(Row::from($row));
    }

    #[\Override]
    public function save(Invoice $invoice): void
    {
        $events = $this->db->transaction(function() use ($invoice): array {
            if ($invoice->isNew()) {
                $this->insert($invoice);
            } else {
                $this->update($invoice);
            }

            $events = $invoice->releaseEvents();

            foreach ($events as $event) {
                if ($event instanceof InvoiceSendRequested) {
                    $this->outbox->append($event);
                }
            }

            return $events;
        });

        foreach ($events as $event) {
            $this->events->dispatch($event);
        }
    }

    private function insert(Invoice $invoice): void
    {
        $this->invoices()->insert([
            'id' => $invoice->id->toString(),
            'customer_id' => $invoice->customer->reference?->value,
            'customer_name' => $invoice->customer->name->value,
            'customer_email' => $invoice->customer->email->value,
            'currency' => $invoice->currency->getCode(),
            'status' => $invoice->status->value,
            'version' => 1,
            'created_at' => Row::formatDate($invoice->createdAt),
            'updated_at' => Row::formatDate($invoice->updatedAt),
        ]);

        $lines = array_map(
            static fn(ProductLine $line): array => [
                'invoice_id' => $invoice->id->toString(),
                'position' => $line->position,
                'product_name' => $line->name->value,
                'quantity' => $line->quantity->value,
                'unit_price' => $line->unitPrice->minorUnits(),
            ],
            $invoice->productLines->toList(),
        );

        if ($lines !== []) {
            $this->db->table(self::PRODUCT_LINES)->insert($lines);
        }
    }

    private function update(Invoice $invoice): void
    {
        $updated = $this->invoices()
            ->where('id', $invoice->id->toString())
            ->where('version', $invoice->version)
            ->update([
                'status' => $invoice->status->value,
                'version' => $invoice->version + 1,
                'updated_at' => Row::formatDate($invoice->updatedAt),
            ]);

        if ($updated !== 1) {
            throw ConcurrentInvoiceModification::of($invoice->id, $invoice->version);
        }
    }

    private function map(Row $row): Invoice
    {
        $id = InvoiceId::fromString($row->string('id'));
        $currency = new Currency($row->nonEmptyString('currency'));
        $customerId = $row->nullableString('customer_id');

        return Invoice::reconstitute(
            $id,
            new CustomerSnapshot(
                CustomerName::fromString($row->string('customer_name')),
                EmailAddress::fromString($row->string('customer_email')),
                $customerId === null ? null : CustomerId::fromString($customerId),
            ),
            $currency,
            ProductLines::of($currency, $this->productLines($id, $currency)),
            InvoiceStatus::from($row->string('status')),
            $row->date('created_at'),
            $row->date('updated_at'),
            $row->int('version'),
        );
    }

    /**
     * @return list<ProductLine>
     */
    private function productLines(InvoiceId $id, Currency $currency): array
    {
        $lines = [];

        foreach ($this->db->table(self::PRODUCT_LINES)->where('invoice_id', $id->toString())->orderBy('position')->get() as $line) {
            $row = Row::from($line);
            $position = $row->int('position');

            $lines[] = new ProductLine(
                $position,
                ProductName::fromString($row->string('product_name'), $position),
                Quantity::of($row->int('quantity'), $position),
                UnitPrice::ofMinorUnits($row->int('unit_price'), $currency, $position),
            );
        }

        return $lines;
    }

    private function invoices(): Builder
    {
        return $this->db->table(self::INVOICES);
    }
}
