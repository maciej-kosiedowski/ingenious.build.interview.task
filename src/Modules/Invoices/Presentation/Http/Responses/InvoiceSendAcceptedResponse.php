<?php

declare(strict_types=1);

namespace Modules\Invoices\Presentation\Http\Responses;

use Illuminate\Contracts\Support\Responsable;
use Illuminate\Http\JsonResponse;
use Modules\Invoices\Presentation\Http\Resources\SendInvoiceResource;
use Symfony\Component\HttpFoundation\Response;

/**
 * 202 Accepted: the invoice is in "sending" status and the e-mail is delivered asynchronously.
 *
 * Clients poll the Location URL until the status is "sent-to-client".
 */
final readonly class InvoiceSendAcceptedResponse implements Responsable
{
    public function __construct(
        private SendInvoiceResource $resource,
        private string $location,
    ) {}

    #[\Override]
    public function toResponse($request): JsonResponse
    {
        return new JsonResponse($this->resource, Response::HTTP_ACCEPTED, ['Location' => $this->location]);
    }
}
