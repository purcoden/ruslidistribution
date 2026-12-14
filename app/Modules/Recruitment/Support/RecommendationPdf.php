<?php

namespace App\Modules\Recruitment\Support;

use App\Modules\Quotations\Support\QuotationPdf;
use App\Modules\Recruitment\Models\Application;
use App\Modules\Recruitment\Models\JobPosting;
use App\Support\CompanyContext;
use Dompdf\Dompdf;
use Dompdf\Options;

/**
 * Paket Rekomendasi: daftar kandidat shortlist per lowongan untuk ditinjau dan ditandatangani management secara manual.
 * Berisi identitas, skor, hasil penyaring, dan catatan HRD. Tidak memuat CV, jawaban lengkap, atau data sensitif.
 */
final class RecommendationPdf
{
    public function __construct(private readonly CompanyContext $context) {}

    public function render(JobPosting $job): string
    {
        $company = $this->context->current();
        $logo = $company->logo_path && is_file(public_path($company->logo_path)) ? public_path($company->logo_path) : null;

        $applications = Application::query()->where('job_id', $job->getKey())->whereIn('stage', Application::RECOMMENDED_STAGES)
            ->with(['candidate:id,name,email,phone_e164', 'events' => fn ($q) => $q->where('type', 'note')])->ranked()->get();

        $html = view('recruitment.recommendation-pdf', [
            'job' => $job, 'company' => $company, 'applications' => $applications, 'generatedAt' => now(),
            'logo' => $logo ? 'data:image/png;base64,'.base64_encode((string) file_get_contents($logo)) : null,
            'palette' => QuotationPdf::PALETTES[$company->code] ?? QuotationPdf::PALETTES['BGT'],
        ])->render();

        $options = new Options;
        $options->setIsRemoteEnabled(false);
        $options->setIsPhpEnabled(false);
        $options->setChroot([public_path(), resource_path()]);
        $options->setDefaultFont('DejaVu Sans');

        $pdf = new Dompdf($options);
        $pdf->loadHtml($html, 'UTF-8');
        $pdf->setPaper('A4', 'landscape');
        $pdf->render();

        return (string) $pdf->output();
    }
}
