<?php

declare(strict_types=1);

namespace Modules\Invoices\Application\Security;

/**
 * Who performs a use case. Anonymous until the application gets authentication.
 */
final readonly class Actor
{
    private function __construct(
        public ?string $userId,
    ) {}

    public static function anonymous(): self
    {
        return new self(null);
    }

    public static function user(string $userId): self
    {
        return new self($userId);
    }

    public function isAnonymous(): bool
    {
        return $this->userId === null;
    }
}
