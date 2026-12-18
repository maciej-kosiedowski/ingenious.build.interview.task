<?php

declare(strict_types=1);

namespace Modules\Invoices\Presentation\Http\Responses;

use Illuminate\Contracts\Support\Responsable;
use Illuminate\Http\JsonResponse;
use Modules\Invoices\Presentation\Http\Resources\InvoiceResource;
use Symfony\Component\HttpFoundation\Response;

/**
 * 200 OK with the JSON representation of an invoice. The representation depends on the Accept header.
 */
final readonly class InvoiceResponse implements Responsable
{
    public function __construct(
        private InvoiceResource $resource,
    ) {}

    #[\Override]
    public function toResponse($request): JsonResponse
    {
        return new JsonResponse($this->resource, Response::HTTP_OK, ['Vary' => 'Accept']);
    }
}
