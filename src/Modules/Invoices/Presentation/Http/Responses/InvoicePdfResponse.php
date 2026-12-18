<?php

declare(strict_types=1);

namespace Modules\Invoices\Presentation\Http\Responses;

use Illuminate\Contracts\Support\Responsable;
use Modules\Invoices\Application\Document\RenderedDocument;
use Symfony\Component\HttpFoundation\HeaderUtils;
use Symfony\Component\HttpFoundation\Response;

/**
 * 200 OK with the PDF of an invoice, displayed inline by browsers.
 *
 * The document contains personal data, so it is never stored by shared caches.
 */
final readonly class InvoicePdfResponse implements Responsable
{
    public function __construct(
        private RenderedDocument $document,
    ) {}

    #[\Override]
    public function toResponse($request): Response
    {
        return new Response($this->document->content, Response::HTTP_OK, [
            'Content-Type' => $this->document->mediaType,
            'Content-Disposition' => HeaderUtils::makeDisposition(
                HeaderUtils::DISPOSITION_INLINE,
                $this->document->fileName,
            ),
            'Content-Length' => (string) strlen($this->document->content),
            'Cache-Control' => 'private, no-store',
            'X-Content-Type-Options' => 'nosniff',
            'Vary' => 'Accept',
        ]);
    }
}
