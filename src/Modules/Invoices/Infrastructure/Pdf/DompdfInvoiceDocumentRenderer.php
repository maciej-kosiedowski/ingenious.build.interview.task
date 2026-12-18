<?php

declare(strict_types=1);

namespace Modules\Invoices\Infrastructure\Pdf;

use Dompdf\Dompdf;
use Dompdf\Options;
use Modules\Invoices\Application\Document\InvoiceDocumentRenderer;
use Modules\Invoices\Application\Document\RenderedDocument;
use Modules\Invoices\Application\GetInvoice\InvoiceView;

/**
 * Renders invoices to PDF with Dompdf in a locked-down configuration: no remote resources, no PHP,
 * no JavaScript, only the `file://` protocol, and the default chroot limited to the Dompdf package.
 */
final readonly class DompdfInvoiceDocumentRenderer implements InvoiceDocumentRenderer
{
    public const string MEDIA_TYPE = 'application/pdf';

    public function __construct(
        private InvoiceHtmlTemplate $template,
        private string $workingDirectory,
    ) {}

    #[\Override]
    public function render(InvoiceView $invoice): RenderedDocument
    {
        $dompdf = new Dompdf($this->options());
        $dompdf->loadHtml($this->template->render($invoice), 'UTF-8');
        $dompdf->setPaper('Letter');
        $dompdf->render();

        $content = $dompdf->output();

        if (! is_string($content) || $content === '') {
            throw new \RuntimeException(sprintf('Dompdf returned no content for invoice %s.', $invoice->id));
        }

        return new RenderedDocument($content, self::MEDIA_TYPE, sprintf('invoice-%s.pdf', $invoice->id));
    }

    private function options(): Options
    {
        if (! is_dir($this->workingDirectory) && ! mkdir($this->workingDirectory, 0o775, true) && ! is_dir($this->workingDirectory)) {
            throw new \RuntimeException(sprintf('Cannot create directory "%s".', $this->workingDirectory));
        }

        $options = new Options();
        $options->setIsRemoteEnabled(false);
        $options->setIsPhpEnabled(false);
        $options->setIsJavascriptEnabled(false);
        $options->setAllowedProtocols(['file://' => ['rules' => []]]);
        $options->setDefaultFont('DejaVu Sans');
        $options->setFontCache($this->workingDirectory);
        $options->setTempDir($this->workingDirectory);

        return $options;
    }
}
