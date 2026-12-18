<?php

declare(strict_types=1);

namespace Modules\Invoices\Presentation\Http;

use Illuminate\Http\JsonResponse;
use Modules\Invoices\Application\Security\AccessDenied;
use Modules\Invoices\Domain\Exception\ConcurrentInvoiceModification;
use Modules\Invoices\Domain\Exception\InvalidInvoiceData;
use Modules\Invoices\Domain\Exception\InvalidInvoiceStatusTransition;
use Modules\Invoices\Domain\Exception\InvoiceCannotBeSent;
use Modules\Invoices\Domain\Exception\InvoiceDomainException;
use Modules\Invoices\Domain\Exception\InvoiceNotFound;
use Modules\Shared\Presentation\Http\ProblemDetails;
use Symfony\Component\HttpFoundation\Response;

/**
 * Maps Invoices exceptions to RFC 9457 problem details.
 *
 * 404: unknown invoice, 409: state conflict (status or concurrent update), 422: invalid content, 403: denied.
 */
final readonly class InvoiceExceptionRenderer
{
    private const string TYPE_PREFIX = 'https://invoices.example/problems/';

    public function render(InvoiceDomainException|AccessDenied $exception): JsonResponse
    {
        return match (true) {
            $exception instanceof InvoiceNotFound => $this->problem(Response::HTTP_NOT_FOUND, 'invoice-not-found', $exception),
            $exception instanceof InvalidInvoiceStatusTransition => $this->problem(
                Response::HTTP_CONFLICT,
                'invalid-status-transition',
                $exception,
                ['current_status' => $exception->from->value, 'requested_status' => $exception->to->value],
            ),
            $exception instanceof ConcurrentInvoiceModification => $this->problem(Response::HTTP_CONFLICT, 'concurrent-modification', $exception),
            $exception instanceof InvoiceCannotBeSent => $this->problem(Response::HTTP_UNPROCESSABLE_ENTITY, 'invoice-cannot-be-sent', $exception),
            $exception instanceof InvalidInvoiceData => $this->problem(
                Response::HTTP_UNPROCESSABLE_ENTITY,
                'invalid-invoice-data',
                $exception,
                ['errors' => [$exception->field => [$exception->getMessage()]]],
            ),
            $exception instanceof AccessDenied => $this->problem(Response::HTTP_FORBIDDEN, 'access-denied', $exception),
            default => $this->problem(Response::HTTP_UNPROCESSABLE_ENTITY, 'invoice-rule-violation', $exception),
        };
    }

    /**
     * @param array<string, mixed> $extensions
     */
    private function problem(int $status, string $type, \Throwable $exception, array $extensions = []): JsonResponse
    {
        return new ProblemDetails(
            $status,
            Response::$statusTexts[$status] ?? 'Error',
            $exception->getMessage(),
            self::TYPE_PREFIX . $type,
            $extensions,
        )->toResponse();
    }
}
