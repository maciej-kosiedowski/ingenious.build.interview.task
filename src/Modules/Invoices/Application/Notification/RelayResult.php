<?php

declare(strict_types=1);

namespace Modules\Invoices\Application\Notification;

/**
 * Outcome of one relay run.
 */
final readonly class RelayResult
{
    public function __construct(
        public int $dispatched = 0,
        public int $retried = 0,
        public int $failed = 0,
    ) {}

    #[\NoDiscard]
    public function withDispatched(): self
    {
        return clone($this, ['dispatched' => $this->dispatched + 1]);
    }

    #[\NoDiscard]
    public function withRetried(): self
    {
        return clone($this, ['retried' => $this->retried + 1]);
    }

    #[\NoDiscard]
    public function withFailed(): self
    {
        return clone($this, ['failed' => $this->failed + 1]);
    }
}
