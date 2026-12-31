<?php

namespace App\Service;

use App\Entity\Invoice;
use Dompdf\Dompdf;
use Dompdf\Options;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Twig\Environment;

final class InvoicePdf
{
    public function __construct(
        private Environment $twig,
        private InvoiceService $service,
        #[Autowire('%kernel.project_dir%')] private string $projectDir,
    ) {}

    public function html(Invoice $invoice): string
    {
        $address = preg_replace('/(?<=[^\s,\n])(?=\d{5}\s+\p{L})/u', "\n", $invoice->getClientAddress());
        $html = $this->twig->render('admin/invoices/pdf.html.twig', [
            'invoice' => $invoice, 'totals' => $this->service->totals($invoice->getItems(), $invoice->getDeductions()),
            'bank' => InvoiceService::BANK_ACCOUNTS[$invoice->getBankAccount()],
            'addressLines' => preg_split('/[\r\n,]+/u', $address) ?: [],
            'logo' => 'data:image/png;base64,'.base64_encode(file_get_contents($this->projectDir.'/logo.png')),
        ]);
        if (!$invoice->getHiddenTexts()) return $html;

        $document = new \DOMDocument('1.0', 'UTF-8');
        $previous = libxml_use_internal_errors(true);
        try {
            $document->loadHTML('<?xml encoding="UTF-8">'.$html, LIBXML_NONET);
            foreach ($document->childNodes as $child) {
                if ($child->nodeType === XML_PI_NODE) $document->removeChild($child);
            }
            $nodes = (new \DOMXPath($document))->query('//body//text()[not(ancestor::style) and not(ancestor::script)]');
            foreach ($nodes as $node) $node->nodeValue = str_replace($invoice->getHiddenTexts(), '', $node->nodeValue);

            return $document->saveHTML();
        } finally {
            libxml_clear_errors();
            libxml_use_internal_errors($previous);
        }
    }

    public function generate(Invoice $invoice): string
    {
        $cache = $this->projectDir.'/var/invoice-pdf';
        if (!is_dir($cache) && !@mkdir($cache, 0770, true) && !is_dir($cache)) throw new \RuntimeException('Le dossier temporaire des PDF ne peut pas être créé.');
        $options = new Options();
        $options->set('defaultFont', 'DejaVu Sans');
        $options->set('isRemoteEnabled', false);
        $options->set('isPhpEnabled', false);
        $options->set('isJavascriptEnabled', false);
        $options->set('fontCache', $cache);
        $options->set('tempDir', $cache);
        $pdf = new Dompdf($options);
        $pdf->loadHtml($this->html($invoice), 'UTF-8');
        $pdf->setPaper('A4', 'portrait');
        $pdf->render();
        if (!in_array('footer', $invoice->getHiddenSections(), true)) {
            $font = $pdf->getFontMetrics()->getFont('DejaVu Sans', 'normal');
            $pdf->getCanvas()->page_text(500, 813, 'Page {PAGE_NUM} / {PAGE_COUNT}', $font, 8, [0.2, 0.2, 0.2]);
        }

        return $pdf->output();
    }
}
