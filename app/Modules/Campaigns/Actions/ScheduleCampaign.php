<?php

namespace App\Modules\Campaigns\Actions;

use App\Models\User;
use App\Modules\Campaigns\Models\Campaign;
use App\Modules\Campaigns\Models\CampaignRecipient;
use App\Modules\Campaigns\Support\AudienceBuilder;
use App\Modules\Campaigns\Support\CampaignRuleException;
use App\Modules\Notifications\Support\Notifier;
use App\Modules\Organization\Support\Access;
use App\Modules\Organization\Support\AccessLevel;
use App\Support\Enums\CampaignChannel;
use App\Support\Enums\CampaignStatus;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Membekukan daftar penerima (snapshot) lalu menjadwalkan kirim otomatis.
 * Campaign milik sales (level Own) menunggu approval supervisor/manager lebih dulu.
 */
final class ScheduleCampaign
{
    public function __construct(private readonly AudienceBuilder $audience, private readonly Access $access, private readonly Notifier $notifier) {}

    /**
     * @throws CampaignRuleException
     */
    public function handle(Campaign $campaign, User $actor, CarbonImmutable $at): Campaign
    {
        if (! $campaign->isEditable()) {
            throw new CampaignRuleException('Hanya draft yang bisa dijadwalkan.');
        }

        if ($at->lt(now()->subMinute())) {
            throw new CampaignRuleException('Waktu kirim tidak boleh di masa lalu.', 'scheduled_at');
        }

        $this->assertComplete($campaign);

        $owner = $campaign->owner()->first();
        $rows = $this->audience->build($owner, $campaign->channel, $campaign->audience ?? []);

        if ($rows === []) {
            throw new CampaignRuleException('Tidak ada penerima yang cocok dengan filter. Periksa filter dan kontak PIC.', 'audience');
        }

        $needsApproval = $this->access->levelFor($actor) === AccessLevel::Own;
        $variants = max(count($campaign->subject_variants ?? []), 1);

        $result = DB::transaction(function () use ($campaign, $at, $rows, $needsApproval, $variants): Campaign {
            $campaign->recipients()->delete();

            foreach (array_chunk($rows, 500) as $chunk) {
                foreach ($chunk as $i => $row) {
                    (new CampaignRecipient($row + ['token' => Str::random(40), 'subject_idx' => $i % $variants, 'campaign_id' => $campaign->getKey()]))->save();
                }
            }

            $campaign->forceFill([
                'status' => $needsApproval ? CampaignStatus::PendingApproval : CampaignStatus::Scheduled,
                'scheduled_at' => $at,
                'approval_note' => null,
            ])->save();

            return $campaign;
        });

        if ($needsApproval) {
            $this->notifier->send($this->notifier->approvers('campaigns.approve', $result->branch_id), 'campaign_approval', 'Campaign menunggu approval', $result->name.' · '.count($rows).' penerima', '/campaigns/'.$result->getKey(), $actor->getKey());
        }

        return $result;
    }

    private function assertComplete(Campaign $campaign): void
    {
        if ($campaign->channel === CampaignChannel::Email) {
            if (blank($campaign->body) || empty(array_filter($campaign->subject_variants ?? []))) {
                throw new CampaignRuleException('Isi subjek dan isi email dulu.');
            }

            return;
        }

        if (blank($campaign->wa_template) || ! $campaign->wa_number_id) {
            throw new CampaignRuleException('Isi nomor pengirim dan nama template WhatsApp dulu.');
        }
    }
}
