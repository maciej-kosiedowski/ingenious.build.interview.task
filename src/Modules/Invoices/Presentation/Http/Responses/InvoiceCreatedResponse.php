<?php

declare(strict_types=1);

namespace Modules\Invoices\Presentation\Http\Responses;

use Illuminate\Contracts\Support\Responsable;
use Illuminate\Http\JsonResponse;
use Modules\Invoices\Presentation\Http\Resources\CreatedInvoiceResource;
use Symfony\Component\HttpFoundation\Response;

/**
 * 201 Created with the new invoice and its URL in the Location header.
 */
final readonly class InvoiceCreatedResponse implements Responsable
{
    public function __construct(
        private CreatedInvoiceResource $resource,
        private string $location,
    ) {}

    #[\Override]
    public function toResponse($request): JsonResponse
    {
        return new JsonResponse($this->resource, Response::HTTP_CREATED, ['Location' => $this->location]);
    }
}
