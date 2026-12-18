<?php

declare(strict_types=1);

namespace Modules\Invoices\Infrastructure\Console;

use Illuminate\Console\Command;
use Modules\Invoices\Application\Notification\RelayInvoiceNotifications;

/**
 * Scheduled safety net: delivers outbox entries that the queued relay did not deliver.
 */
final class RelayInvoiceNotificationsCommand extends Command
{
    /**
     * @var string
     */
    #[\Override]
    protected $signature = 'invoices:notifications:relay {--limit=50 : Maximum number of entries to deliver}';

    /**
     * @var string
     */
    #[\Override]
    protected $description = 'Deliver pending invoice notifications from the outbox';

    public function __construct(
        private readonly RelayInvoiceNotifications $relay,
    ) {
        parent::__construct();
    }

    public function handle(): int
    {
        $limit = filter_var($this->option('limit'), FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);

        if ($limit === false) {
            $this->error('The --limit option must be a positive integer.');

            return self::INVALID;
        }

        $result = $this->relay->relay($limit);

        $this->info(sprintf(
            'Dispatched: %d, retry scheduled: %d, failed: %d.',
            $result->dispatched,
            $result->retried,
            $result->failed,
        ));

        return self::SUCCESS;
    }
}
