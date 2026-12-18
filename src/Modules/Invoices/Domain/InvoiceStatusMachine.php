<?php

declare(strict_types=1);

namespace Modules\Invoices\Domain;

use Modules\Invoices\Domain\Exception\InvalidInvoiceStatusTransition;

/**
 * State machine of the invoice lifecycle: draft -> sending -> sent-to-client.
 *
 * The transition table is the single place that defines legal status changes.
 */
final readonly class InvoiceStatusMachine
{
    /**
     * @return list<InvoiceStatus>
     */
    public static function allowedTransitionsFrom(InvoiceStatus $from): array
    {
        return match ($from) {
            InvoiceStatus::Draft => [InvoiceStatus::Sending],
            InvoiceStatus::Sending => [InvoiceStatus::SentToClient],
            InvoiceStatus::SentToClient => [],
        };
    }

    public static function canTransition(InvoiceStatus $from, InvoiceStatus $to): bool
    {
        return in_array($to, self::allowedTransitionsFrom($from), true);
    }

    /**
     * @throws InvalidInvoiceStatusTransition when the table does not allow the move
     */
    #[\NoDiscard]
    public static function transition(InvoiceStatus $from, InvoiceStatus $to): InvoiceStatus
    {
        if (! self::canTransition($from, $to)) {
            throw InvalidInvoiceStatusTransition::between($from, $to);
        }

        return $to;
    }
}
