<?php

declare(strict_types=1);

namespace Modules\Shared\Presentation\Http;

use Illuminate\Http\JsonResponse;
use Symfony\Component\HttpFoundation\Response;

/**
 * Error response in the RFC 9457 "Problem Details for HTTP APIs" format.
 */
final readonly class ProblemDetails
{
    public const string MEDIA_TYPE = 'application/problem+json';

    /**
     * @param array<string, mixed> $extensions
     */
    public function __construct(
        public int $status,
        public string $title,
        public string $detail,
        public string $type = 'about:blank',
        public array $extensions = [],
    ) {}

    public static function fromStatus(int $status, string $detail): self
    {
        $title = Response::$statusTexts[$status] ?? 'Error';

        return new self($status, $title, $detail !== '' ? $detail : $title);
    }

    public function toResponse(): JsonResponse
    {
        return new JsonResponse(
            [
                'type' => $this->type,
                'title' => $this->title,
                'status' => $this->status,
                'detail' => $this->detail,
                ...$this->extensions,
            ],
            $this->status,
            ['Content-Type' => self::MEDIA_TYPE],
        );
    }
}
