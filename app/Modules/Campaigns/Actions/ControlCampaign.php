<?php

namespace App\Modules\Campaigns\Actions;

use App\Modules\Campaigns\Models\Campaign;
use App\Modules\Campaigns\Support\CampaignRuleException;
use App\Support\Enums\CampaignStatus;
use App\Support\Enums\RecipientStatus;
use Illuminate\Support\Facades\DB;

/**
 * Jeda, lanjutkan, batalkan, dan kirim ulang penerima yang gagal.
 */
final class ControlCampaign
{
    /**
     * @throws CampaignRuleException
     */
    public function pause(Campaign $campaign): Campaign
    {
        return $this->transition($campaign, [CampaignStatus::Scheduled, CampaignStatus::Sending], 'Hanya campaign terjadwal/berjalan yang bisa dijeda.', fn (Campaign $c) => $c->forceFill(['status' => CampaignStatus::Paused])->save());
    }

    /**
     * @throws CampaignRuleException
     */
    public function resume(Campaign $campaign): Campaign
    {
        return $this->transition($campaign, [CampaignStatus::Paused], 'Campaign ini tidak sedang dijeda.', function (Campaign $c): void {
            $c->forceFill(['status' => $c->started_at ? CampaignStatus::Sending : CampaignStatus::Scheduled])->save();
        });
    }

    /**
     * @throws CampaignRuleException
     */
    public function cancel(Campaign $campaign): Campaign
    {
        return $this->transition($campaign, [CampaignStatus::Draft, CampaignStatus::PendingApproval, CampaignStatus::Scheduled, CampaignStatus::Sending, CampaignStatus::Paused], 'Campaign ini sudah selesai atau dibatalkan.', function (Campaign $c): void {
            $c->recipients()->whereIn('status', [RecipientStatus::Pending->value, RecipientStatus::Queued->value])
                ->update(['status' => RecipientStatus::Skipped->value, 'error' => 'Campaign dibatalkan.']);
            $c->forceFill(['status' => CampaignStatus::Cancelled, 'completed_at' => now()])->save();
        });
    }

    /**
     * @throws CampaignRuleException
     */
    public function retryFailed(Campaign $campaign): int
    {
        return DB::transaction(function () use ($campaign): int {
            $fresh = Campaign::query()->lockForUpdate()->findOrFail($campaign->getKey());

            if (! in_array($fresh->status, [CampaignStatus::Sending, CampaignStatus::Completed, CampaignStatus::Paused], true)) {
                throw new CampaignRuleException('Campaign ini belum berjalan.');
            }

            $count = $fresh->recipients()->where('status', RecipientStatus::Failed->value)
                ->update(['status' => RecipientStatus::Pending->value, 'error' => null, 'queued_at' => null]);

            if ($count > 0 && $fresh->status === CampaignStatus::Completed) {
                $fresh->forceFill(['status' => CampaignStatus::Sending, 'completed_at' => null])->save();
            }

            return $count;
        });
    }

    /**
     * @param  list<CampaignStatus>  $allowed
     * @param  \Closure(Campaign): void  $apply
     */
    private function transition(Campaign $campaign, array $allowed, string $message, \Closure $apply): Campaign
    {
        return DB::transaction(function () use ($campaign, $allowed, $message, $apply): Campaign {
            $fresh = Campaign::query()->lockForUpdate()->findOrFail($campaign->getKey());

            if (! in_array($fresh->status, $allowed, true)) {
                throw new CampaignRuleException($message);
            }

            $apply($fresh);

            return $fresh;
        });
    }
}
