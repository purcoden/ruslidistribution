<?php

namespace App\Modules\Campaigns\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Campaigns\Models\CampaignClick;
use App\Modules\Campaigns\Models\CampaignRecipient;
use App\Modules\Campaigns\Models\Suppression;
use App\Modules\Campaigns\Support\EmailContent;
use App\Support\CompanyContext;
use App\Support\Enums\RecipientStatus;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\View\View;

/**
 * Tautan di dalam email blast yang dibuka tanpa login: piksel pelacak buka dan berhenti berlangganan.
 * Penerima dikenali dari token acak 40 karakter; konteks perusahaan diambil dari baris penerima itu.
 */
class PublicRecipientController extends Controller
{
    private const PIXEL = 'R0lGODlhAQABAIAAAAAAAP///yH5BAEAAAAALAAAAAABAAEAAAIBRAA7';

    public function __construct(private readonly CompanyContext $context) {}

    public function open(string $token): Response
    {
        $recipient = $this->find($token);

        if ($recipient) {
            $this->context->using($recipient->company_id, fn () => $recipient->advanceTo(RecipientStatus::Read));
        }

        return response(base64_decode(self::PIXEL), 200, [
            'Content-Type' => 'image/gif',
            'Cache-Control' => 'no-store, private',
        ]);
    }

    /**
     * Klik tautan di email: catat lalu alihkan. Tautan harus bertanda tangan dari kami dan berskema https.
     */
    public function click(Request $request, string $token): RedirectResponse
    {
        abort_unless($request->hasValidSignature(), 404);

        $url = EmailContent::decodeUrl((string) $request->query('u'));
        abort_if($url === null, 404);

        $recipient = $this->find($token);

        if ($recipient) {
            $this->context->using($recipient->company_id, function () use ($recipient, $url): void {
                CampaignClick::query()->create(['campaign_id' => $recipient->campaign_id, 'recipient_id' => $recipient->getKey(), 'url' => $url]);
                $recipient->advanceTo(RecipientStatus::Read);
                $recipient->forceFill(['clicked_at' => $recipient->clicked_at ?? now()])->save();
            });
        }

        return redirect()->away($url);
    }

    public function show(string $token): View
    {
        $recipient = $this->find($token);
        abort_if($recipient === null, 404);

        return view('public.unsubscribe', ['token' => $token, 'address' => $this->mask($recipient->address), 'done' => false]);
    }

    /**
     * POST agar pemindai tautan di kotak masuk tidak berhenti-berlangganan-kan orang secara tak sengaja;
     * juga melayani One-Click (RFC 8058) dari klien email.
     */
    public function store(string $token, Request $request): View
    {
        $recipient = $this->find($token);
        abort_if($recipient === null, 404);

        $this->context->using($recipient->company_id, function () use ($recipient): void {
            Suppression::add('email', $recipient->address, 'unsubscribe');

            CampaignRecipient::query()->where('address', $recipient->address)
                ->whereIn('status', [RecipientStatus::Pending->value, RecipientStatus::Queued->value])
                ->update(['status' => RecipientStatus::Skipped->value, 'error' => 'Penerima berhenti berlangganan.']);
        });

        return view('public.unsubscribe', ['token' => $token, 'address' => $this->mask($recipient->address), 'done' => true]);
    }

    private function find(string $token): ?CampaignRecipient
    {
        if (! preg_match('/^[A-Za-z0-9]{40}$/', $token)) {
            return null;
        }

        return $this->context->unscoped(fn () => CampaignRecipient::query()->where('token', $token)->first());
    }

    private function mask(string $email): string
    {
        [$user, $domain] = array_pad(explode('@', $email, 2), 2, '');

        return mb_substr($user, 0, 2).str_repeat('•', max(1, mb_strlen($user) - 2)).'@'.$domain;
    }
}
