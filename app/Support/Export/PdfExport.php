<?php

namespace App\Support\Export;

use Dompdf\Dompdf;
use Dompdf\Options;
use Illuminate\Http\Response;

/**
 * Unduhan PDF berkop lengkap dengan logo perusahaan aktif.
 */
final class PdfExport
{
    public static function render(Report $report, ?ExportKop $kop = null): string
    {
        $html = view('exports.pdf', [
            'report' => $report,
            'kop' => $kop ?? ExportKop::current(),
            'sections' => array_map(fn (array $s) => [...$s, 'rows' => is_array($s['rows']) ? $s['rows'] : iterator_to_array($s['rows'], false)], $report->sections),
        ])->render();

        $options = new Options;
        $options->setIsRemoteEnabled(false);
        $options->setIsPhpEnabled(false);
        $options->setChroot([public_path(), resource_path()]);
        $options->setDefaultFont('DejaVu Sans');

        $pdf = new Dompdf($options);
        $pdf->loadHtml($html, 'UTF-8');
        $pdf->setPaper('A4', $report->landscape ? 'landscape' : 'portrait');
        $pdf->render();

        return (string) $pdf->output();
    }

    public static function download(Report $report, string $filename, ?ExportKop $kop = null): Response
    {
        return response(self::render($report, $kop), 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'attachment; filename="'.$filename.'"',
            'Cache-Control' => 'private, no-store', 'X-Content-Type-Options' => 'nosniff',
        ]);
    }
}
