<?php

declare(strict_types=1);

namespace Tests\Feature\Invoices\Support;

use Modules\Invoices\Application\Notification\InvoiceNotification;
use Modules\Invoices\Application\Notification\InvoiceNotifier;

final class FakeInvoiceNotifier implements InvoiceNotifier
{
    /**
     * @var list<InvoiceNotification>
     */
    public private(set) array $sent = [];

    public private(set) int $calls = 0;

    private function __construct(
        private ?\Throwable $failure,
    ) {}

    public static function working(): self
    {
        return new self(null);
    }

    public static function failingWith(\Throwable $failure): self
    {
        return new self($failure);
    }

    public function recover(): void
    {
        $this->failure = null;
    }

    #[\Override]
    public function send(InvoiceNotification $notification): void
    {
        $this->calls++;

        if ($this->failure instanceof \Throwable) {
            throw $this->failure;
        }

        $this->sent[] = $notification;
    }
}
