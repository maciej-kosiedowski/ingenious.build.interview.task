<?php

declare(strict_types=1);

namespace Modules\Invoices\Infrastructure\Console;

use Illuminate\Console\Command;
use Modules\Invoices\Application\Notification\NotificationOutbox;
use Psr\Clock\ClockInterface;

/**
 * Operator command: moves permanently failed notifications back to pending, for example after a provider outage.
 */
final class RetryFailedInvoiceNotificationsCommand extends Command
{
    /**
     * @var string
     */
    #[\Override]
    protected $signature = 'invoices:notifications:retry-failed';

    /**
     * @var string
     */
    #[\Override]
    protected $description = 'Move failed invoice notifications back to the outbox queue';

    public function __construct(
        private readonly NotificationOutbox $outbox,
        private readonly ClockInterface $clock,
    ) {
        parent::__construct();
    }

    public function handle(): int
    {
        $count = $this->outbox->requeueFailed($this->clock->now());

        $this->info(sprintf('Requeued %d failed notification(s).', $count));

        return self::SUCCESS;
    }
}
