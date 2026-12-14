<?php

namespace App\Modules\Campaigns\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Campaigns\Models\Campaign;
use App\Modules\Campaigns\Support\EmailBlocks;
use App\Modules\Campaigns\Support\EmailContent;
use App\Modules\Campaigns\Support\Personalizer;
use App\Modules\Organization\Models\Company;
use App\Support\CompanyContext;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Gate;

/**
 * Pratinjau isi email di dalam iframe sewarga (same-origin). Halamannya dilayani dengan kebijakan
 * keamanan sendiri: tanpa skrip, gambar hanya dari https, boleh dibingkai oleh aplikasi ini saja.
 */
class CampaignPreviewController extends Controller
{
    public function __construct(private readonly EmailContent $content, private readonly Personalizer $personalizer) {}

    /** Pratinjau dari formulir yang belum disimpan. */
    public function draft(Request $request): Response
    {
        Gate::authorize('create', Campaign::class);

        $data = $request->validate([
            'blocks' => ['nullable', 'array', 'max:'.EmailBlocks::MAX_BLOCKS],
            'preheader' => ['nullable', 'string', 'max:150'],
            'subject_variants' => ['nullable'],
            'body' => ['nullable', 'string', 'max:10000'],
        ]);

        $campaign = new Campaign([
            'blocks' => EmailBlocks::normalize((array) ($data['blocks'] ?? [])) ?: null,
            'preheader' => $data['preheader'] ?? null,
            'body' => $data['body'] ?? null,
            'subject_variants' => array_values(array_filter(array_map('trim', is_array($data['subject_variants'] ?? null) ? $data['subject_variants'] : (preg_split('/\R/', (string) ($data['subject_variants'] ?? '')) ?: [])), 'strlen')),
        ]);

        return $this->render($request, $campaign);
    }

    public function saved(Request $request, Campaign $campaign): Response
    {
        Gate::authorize('view', $campaign);

        return $this->render($request, $campaign);
    }

    private function render(Request $request, Campaign $campaign): Response
    {
        $company = Company::query()->findOrFail(app(CompanyContext::class)->id());
        $values = ['nama' => 'Ibu Ratih Kusuma', 'perusahaan' => 'PT Contoh Niaga', 'sales' => $request->user()->name, 'company' => $company->name, 'telepon' => (string) $request->user()->phone, 'wa' => '628123456789'];

        $body = '<div style="font-size:15px;line-height:1.6;">'.$this->content->html($campaign, $values).'</div>'
            .'<p style="margin:20px 0 0;">Salam,<br><strong>'.e($request->user()->name).'</strong><br>'.e($company->name).'</p>';
        $footer = e($company->legal_name ?: $company->name).'<br>Tidak ingin menerima email ini lagi? <span style="color:#087a30;text-decoration:underline;">Berhenti berlangganan</span>.';

        $html = view('mail.layout', [
            'company' => $company, 'body' => $body, 'footer' => $footer, 'preheader' => $this->content->preheader($campaign, $values),
        ])->render();

        $subject = $this->personalizer->subjectFor($campaign, 0, $values);
        $bar = '<div style="font:13px Arial;padding:10px 16px;background:#fff;border-bottom:1px solid #e4e7ec;color:#475467;">Subjek: <strong style="color:#101828;">'.e($subject ?: '(belum diisi)').'</strong></div>';

        return response(str_replace('<body style="', '<body style="', preg_replace('/(<body[^>]*>)/', '$1'.$bar, $html, 1)), 200, [
            'Content-Type' => 'text/html; charset=UTF-8',
            'X-Frame-Options' => 'SAMEORIGIN',
            'Content-Security-Policy' => "default-src 'none'; style-src 'unsafe-inline'; img-src 'self' https: data:; frame-ancestors 'self'; form-action 'none'",
            'Cache-Control' => 'no-store',
        ]);
    }
}
