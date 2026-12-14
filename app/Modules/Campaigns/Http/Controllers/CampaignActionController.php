<?php

namespace App\Modules\Campaigns\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Campaigns\Actions\ControlCampaign;
use App\Modules\Campaigns\Actions\DecideCampaignApproval;
use App\Modules\Campaigns\Actions\ScheduleCampaign;
use App\Modules\Campaigns\Mail\CampaignMail;
use App\Modules\Campaigns\Models\Campaign;
use App\Modules\Campaigns\Models\CampaignRecipient;
use App\Modules\Campaigns\Support\CampaignRuleException;
use App\Modules\Campaigns\Support\EmailContent;
use App\Modules\Campaigns\Support\Personalizer;
use App\Support\Enums\CampaignChannel;
use App\Support\Enums\RecipientStatus;
use Carbon\CarbonImmutable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Mail;

/**
 * Tindakan atas campaign: jadwalkan, approval, jeda/lanjut/batal, kirim ulang yang gagal, kirim tes.
 */
class CampaignActionController extends Controller
{
    public function schedule(Request $request, Campaign $campaign, ScheduleCampaign $action): RedirectResponse
    {
        Gate::authorize('manage', $campaign);

        $data = $request->validate([
            'date' => ['required', 'date_format:Y-m-d', 'after_or_equal:today'],
            'time' => ['required', 'date_format:H:i'],
        ], ['date.required' => 'Isi tanggal kirim.', 'date.after_or_equal' => 'Tanggal kirim tidak boleh sebelum hari ini.', 'time.required' => 'Isi jam kirim.']);

        return $this->run(function () use ($action, $campaign, $request, $data): Campaign {
            return $action->handle($campaign, $request->user(), CarbonImmutable::parse($data['date'].' '.$data['time'], config('app.timezone')));
        }, fn (Campaign $c) => $c->status->value === 'pending_approval'
            ? 'Campaign diajukan. Akan terkirim setelah disetujui supervisor.'
            : 'Campaign dijadwalkan: '.$c->scheduled_at->translatedFormat('j F Y H.i').'.');
    }

    public function approval(Request $request, Campaign $campaign, DecideCampaignApproval $action): RedirectResponse
    {
        Gate::authorize('approve', $campaign);

        $data = $request->validate(['decision' => ['required', 'in:approve,reject'], 'note' => ['nullable', 'string', 'max:255']]);

        return $this->run(
            fn () => $action->handle($campaign, $request->user(), $data['decision'] === 'approve', $data['note'] ?? null),
            fn () => $data['decision'] === 'approve' ? 'Campaign disetujui dan terjadwal.' : 'Campaign dikembalikan ke draft.',
        );
    }

    public function pause(Campaign $campaign, ControlCampaign $action): RedirectResponse
    {
        Gate::authorize('manage', $campaign);

        return $this->run(fn () => $action->pause($campaign), fn () => 'Campaign dijeda.');
    }

    public function resume(Campaign $campaign, ControlCampaign $action): RedirectResponse
    {
        Gate::authorize('manage', $campaign);

        return $this->run(fn () => $action->resume($campaign), fn () => 'Campaign dilanjutkan.');
    }

    public function cancel(Campaign $campaign, ControlCampaign $action): RedirectResponse
    {
        Gate::authorize('manage', $campaign);

        return $this->run(fn () => $action->cancel($campaign), fn () => 'Campaign dibatalkan.');
    }

    public function retry(Campaign $campaign, ControlCampaign $action): RedirectResponse
    {
        Gate::authorize('manage', $campaign);

        try {
            $count = $action->retryFailed($campaign);
        } catch (CampaignRuleException $e) {
            return back()->withErrors(['status' => $e->getMessage()]);
        }

        return back()->with('status', $count > 0 ? "{$count} penerima dikirim ulang." : 'Tidak ada penerima yang gagal.');
    }

    public function markReplied(Campaign $campaign, CampaignRecipient $recipient): RedirectResponse
    {
        Gate::authorize('manage', $campaign);
        abort_unless($recipient->campaign_id === $campaign->getKey(), 404);

        if (! $recipient->advanceTo(RecipientStatus::Replied)) {
            return back()->withErrors(['status' => 'Penerima ini belum menerima pesan.']);
        }

        return back()->with('status', 'Ditandai sudah membalas.');
    }

    public function test(Request $request, Campaign $campaign, Personalizer $personalizer, EmailContent $content): RedirectResponse
    {
        Gate::authorize('manage', $campaign);

        if ($campaign->channel !== CampaignChannel::Email || ! $campaign->hasEmailContent() || empty($campaign->subject_variants)) {
            return back()->withErrors(['status' => 'Tes hanya untuk campaign email yang subjek dan isinya sudah diisi.']);
        }

        $user = $request->user();
        $company = $campaign->company()->first();
        $values = ['nama' => $user->name, 'perusahaan' => 'PT Contoh Niaga', 'sales' => $campaign->owner()->first()->name, 'company' => $company->name, 'telepon' => (string) $user->phone, 'wa' => ''];

        Mail::to($user->email)->send(new CampaignMail(
            company: $company,
            subjectLine: '[TES] '.$personalizer->subjectFor($campaign, 0, $values),
            bodyHtml: $content->html($campaign, $values),
            senderName: $user->name,
            replyToEmail: $user->email,
            unsubscribeUrl: null,
            oneClickUrl: null,
            pixelUrl: null,
            preheader: $content->preheader($campaign, $values),
        ));

        return back()->with('status', 'Email tes dikirim ke '.$user->email.'.');
    }

    /**
     * @param  \Closure(): Campaign  $work
     * @param  \Closure(Campaign): string  $message
     */
    private function run(\Closure $work, \Closure $message): RedirectResponse
    {
        try {
            $campaign = $work();
        } catch (CampaignRuleException $e) {
            return back()->withErrors([$e->field ?? 'status' => $e->getMessage()]);
        }

        return back()->with('status', $message($campaign));
    }
}
