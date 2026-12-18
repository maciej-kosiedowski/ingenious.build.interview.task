<?php

declare(strict_types=1);

namespace Tests\Unit\Invoices\Fake;

use Modules\Invoices\Application\Notification\InvoiceNotification;
use Modules\Invoices\Application\Notification\InvoiceNotifier;

final class SpyInvoiceNotifier implements InvoiceNotifier
{
    /**
     * @var list<InvoiceNotification>
     */
    public array $sent = [];

    /**
     * @var list<InvoiceNotification>
     */
    public array $attempted = [];

    private ?\Throwable $failure = null;

    #[\Override]
    public function send(InvoiceNotification $notification): void
    {
        $this->attempted[] = $notification;

        if ($this->failure instanceof \Throwable) {
            throw $this->failure;
        }

        $this->sent[] = $notification;
    }

    public function failWith(\Throwable $failure): void
    {
        $this->failure = $failure;
    }

    public function recover(): void
    {
        $this->failure = null;
    }
}
