<?php

declare(strict_types=1);

namespace Modules\Invoices\Domain\Event;

/**
 * A fact the Invoices domain recorded. Persisted together with the aggregate that raised it.
 */
interface DomainEvent
{
    public function occurredAt(): \DateTimeImmutable;
}
