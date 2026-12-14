<?php

namespace App\Modules\Campaigns\Actions;

use App\Models\User;
use App\Modules\Campaigns\Models\Campaign;
use App\Modules\Campaigns\Support\CampaignRuleException;
use App\Modules\Notifications\Support\Notifier;
use App\Support\Enums\CampaignStatus;
use Illuminate\Support\Facades\DB;

final class DecideCampaignApproval
{
    public function __construct(private readonly Notifier $notifier) {}

    /**
     * Menolak mengembalikan campaign ke draft dan membuang snapshot penerima.
     *
     * @throws CampaignRuleException
     */
    public function handle(Campaign $campaign, User $approver, bool $approve, ?string $note): Campaign
    {
        if (! $approve && blank($note)) {
            throw new CampaignRuleException('Tulis alasan penolakan.', 'note');
        }

        $result = DB::transaction(function () use ($campaign, $approver, $approve, $note): Campaign {
            $fresh = Campaign::query()->lockForUpdate()->findOrFail($campaign->getKey());

            if ($fresh->status !== CampaignStatus::PendingApproval) {
                throw new CampaignRuleException('Campaign ini tidak sedang menunggu approval.');
            }

            if ($approve && $fresh->scheduled_at->lt(now())) {
                throw new CampaignRuleException('Waktu kirim sudah lewat. Kembalikan ke draft dan jadwalkan ulang.');
            }

            if (! $approve) {
                $fresh->recipients()->delete();
            }

            $fresh->forceFill([
                'status' => $approve ? CampaignStatus::Scheduled : CampaignStatus::Draft,
                'approved_by' => $approver->getKey(),
                'approved_at' => now(),
                'approval_note' => $note,
                'scheduled_at' => $approve ? $fresh->scheduled_at : null,
            ])->save();

            return $fresh;
        });

        $this->notifier->send($result->owner()->first(), 'campaign_decision', $approve ? 'Campaign disetujui' : 'Campaign dikembalikan', $result->name.($note ? ' — '.$note : ''), '/campaigns/'.$result->getKey(), $approver->getKey());

        return $result;
    }
}
