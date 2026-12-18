<?php

declare(strict_types=1);

namespace Modules\Invoices\Application\Notification;

/**
 * Port that asks for an outbox relay run soon, for example by queueing a job.
 *
 * Best effort: when the request is lost, the scheduled relay still delivers pending notifications.
 */
interface NotificationRelayTrigger
{
    public function requestRelay(): void;
}
