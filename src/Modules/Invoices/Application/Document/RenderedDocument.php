<?php

declare(strict_types=1);

namespace Modules\Invoices\Application\Document;

/**
 * Binary document together with the metadata a client needs to display or save it.
 */
final readonly class RenderedDocument
{
    public function __construct(
        public string $content,
        public string $mediaType,
        public string $fileName,
    ) {}
}
