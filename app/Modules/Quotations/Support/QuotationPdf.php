<?php

namespace App\Modules\Quotations\Support;

use App\Modules\Quotations\Models\Quotation;
use App\Support\CompanyContext;
use Dompdf\Dompdf;
use Dompdf\Options;
use Illuminate\Support\Str;

/**
 * Membuat PDF quotation berkop perusahaan pemilik. Biaya dan margin internal tidak pernah dicetak.
 */
final class QuotationPdf
{
    /** Warna kop per perusahaan, sama dengan mockup PDF (aksen garis, tajuk tabel, baris total). */
    public const PALETTES = [
        'BGT' => ['rule' => '#087A30', 'dark' => '#0A3B1E', 'tint' => '#E8F5EC', 'tintFg' => '#05602A'],
        'BNX' => ['rule' => '#D10A1A', 'dark' => '#06305E', 'tint' => '#E6EEF7', 'tintFg' => '#003A73'],
        'TTL' => ['rule' => '#E01F26', 'dark' => '#0A3572', 'tint' => '#E7EEF9', 'tintFg' => '#0A3F87'],
    ];

    public function __construct(private readonly CompanyContext $context) {}

    public function render(Quotation $quotation): string
    {
        $quotation->load(['customer.primaryContact', 'owner:id,name', 'items.section', 'sections']);
        $company = $this->context->current();
        $logo = $company->logo_path && is_file(public_path($company->logo_path)) ? public_path($company->logo_path) : null;

        $html = view('quotations.pdf', [
            'quotation' => $quotation,
            'company' => $company,
            'logo' => $logo ? 'data:image/png;base64,'.base64_encode((string) file_get_contents($logo)) : null,
            'branch' => $quotation->branch()->first(),
            'palette' => self::PALETTES[$company->code] ?? self::PALETTES['BGT'],
        ])->render();

        $options = new Options;
        $options->setIsRemoteEnabled(false);
        $options->setIsPhpEnabled(false);
        $options->setChroot([public_path(), resource_path()]);
        $options->setDefaultFont('DejaVu Sans');

        $pdf = new Dompdf($options);
        $pdf->loadHtml($html, 'UTF-8');
        $pdf->setPaper('A4');
        $pdf->render();

        return (string) $pdf->output();
    }

    public function filename(Quotation $quotation): string
    {
        return Str::slug(str_replace('/', '-', $quotation->number)).'.pdf';
    }
}
