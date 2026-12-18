<?php

declare(strict_types=1);

namespace Tests\Unit\Invoices\Fake;

use Modules\Invoices\Application\Notification\NotificationRelayTrigger;

final class SpyRelayTrigger implements NotificationRelayTrigger
{
    public int $requests = 0;

    #[\Override]
    public function requestRelay(): void
    {
        $this->requests++;
    }
}
