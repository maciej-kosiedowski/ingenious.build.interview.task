<?php

declare(strict_types=1);

namespace Tests\Feature\Invoices\Support;

use Modules\Notifications\Infrastructure\Drivers\DriverInterface;

final class RecordingDriver implements DriverInterface
{
    /**
     * @var list<array{toEmail: string, subject: string, message: string, reference: string}>
     */
    public private(set) array $sent = [];

    #[\Override]
    public function send(string $toEmail, string $subject, string $message, string $reference): void
    {
        $this->sent[] = ['toEmail' => $toEmail, 'subject' => $subject, 'message' => $message, 'reference' => $reference];
    }
}
