<?php

declare(strict_types=1);

namespace Tests\Unit\Invoices\Fake;

use Modules\Invoices\Application\Security\AccessDenied;
use Modules\Invoices\Application\Security\Actor;
use Modules\Invoices\Application\Security\InvoiceAccessPolicy;
use Modules\Invoices\Application\Security\InvoiceAction;
use Modules\Invoices\Domain\Invoice;

final class RecordingInvoiceAccessPolicy implements InvoiceAccessPolicy
{
    /**
     * @var list<array{actor: Actor, action: InvoiceAction, invoice: ?Invoice}>
     */
    public array $requests = [];

    private function __construct(
        private readonly bool $allow,
    ) {}

    public static function allowing(): self
    {
        return new self(true);
    }

    public static function denying(): self
    {
        return new self(false);
    }

    #[\Override]
    public function authorize(Actor $actor, InvoiceAction $action, ?Invoice $invoice = null): void
    {
        $this->requests[] = ['actor' => $actor, 'action' => $action, 'invoice' => $invoice];

        if (! $this->allow) {
            throw AccessDenied::to($action);
        }
    }
}
