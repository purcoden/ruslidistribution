<?php

namespace App\Modules\Campaigns\Support;

use App\Modules\Campaigns\Mail\CampaignMail;
use App\Modules\Campaigns\Models\CampaignRecipient;
use App\Modules\Campaigns\Models\Suppression;
use App\Modules\Organization\Models\Company;
use App\Support\Enums\CampaignChannel;
use App\Support\Enums\CampaignStatus;
use App\Support\Enums\RecipientStatus;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;

/**
 * Mengirim satu penerima. Semua pemeriksaan dilakukan ulang tepat sebelum kirim karena
 * campaign bisa dijeda/dibatalkan dan orang bisa berhenti berlangganan setelah antre.
 */
final class RecipientSender
{
    public function __construct(
        private readonly Personalizer $personalizer,
        private readonly WhatsAppGateway $whatsapp,
        private readonly EmailContent $content,
    ) {}

    public function send(int $recipientId): void
    {
        $recipient = CampaignRecipient::query()->find($recipientId);

        if (! $recipient || $recipient->status !== RecipientStatus::Queued) {
            return;
        }

        $campaign = $recipient->campaign()->with('owner:id,name,email')->first();

        if ($campaign->status === CampaignStatus::Cancelled) {
            $this->finish($recipient, RecipientStatus::Skipped, 'Campaign dibatalkan.');

            return;
        }

        if ($campaign->status !== CampaignStatus::Sending) {
            // Dijeda: kembalikan ke antrean untuk dilanjutkan nanti.
            $recipient->forceFill(['status' => RecipientStatus::Pending, 'queued_at' => null])->save();

            return;
        }

        if (Suppression::blocks($campaign->channel->value, $recipient->address)) {
            $this->finish($recipient, RecipientStatus::Skipped, 'Penerima berhenti berlangganan.');

            return;
        }

        $company = Company::query()->findOrFail($campaign->company_id);
        $values = $this->personalizer->valuesFor($recipient, $campaign, $company);

        try {
            if ($campaign->channel === CampaignChannel::Email) {
                $this->sendEmail($recipient, $campaign, $company, $values);
                $messageId = null;
            } else {
                $messageId = $this->sendWhatsApp($recipient, $campaign, $values);
            }
        } catch (\Throwable $e) {
            $this->finish($recipient, RecipientStatus::Failed, Str::limit($e->getMessage(), 240, ''));

            return;
        }

        $recipient->forceFill(['provider_message_id' => $messageId, 'error' => null])->save();
        $recipient->advanceTo(RecipientStatus::Sent);
    }

    /**
     * @param  array<string, string>  $values
     */
    private function sendEmail(CampaignRecipient $recipient, $campaign, Company $company, array $values): void
    {
        $mail = new CampaignMail(
            company: $company,
            subjectLine: $this->personalizer->subjectFor($campaign, $recipient->subject_idx, $values),
            bodyHtml: $this->content->html($campaign, $values, $recipient),
            senderName: $campaign->owner->name,
            replyToEmail: $campaign->owner->email,
            unsubscribeUrl: route('unsubscribe.show', $recipient->token),
            oneClickUrl: route('unsubscribe.store', $recipient->token),
            pixelUrl: route('track.open', $recipient->token),
            preheader: $this->content->preheader($campaign, $values),
        );

        Mail::to($recipient->address)->send($mail);
    }

    /**
     * @param  array<string, string>  $values
     */
    private function sendWhatsApp(CampaignRecipient $recipient, $campaign, array $values): string
    {
        $number = $campaign->waNumber()->first();

        if (! $number || ! $number->active) {
            throw new WhatsAppException('Nomor WhatsApp pengirim tidak aktif.');
        }

        $params = array_map(fn (string $p) => $this->personalizer->apply($p, $values), $campaign->wa_params ?? []);

        return $this->whatsapp->sendTemplate($number, $recipient->address, (string) $campaign->wa_template, (string) ($campaign->wa_language ?: 'id'), $params);
    }

    private function finish(CampaignRecipient $recipient, RecipientStatus $status, string $reason): void
    {
        $recipient->forceFill(['status' => $status, 'error' => $reason])->save();
    }
}
