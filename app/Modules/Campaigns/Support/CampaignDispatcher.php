<?php

namespace App\Modules\Campaigns\Support;

use App\Modules\Campaigns\Jobs\SendCampaignRecipient;
use App\Modules\Campaigns\Models\Campaign;
use App\Modules\Campaigns\Models\CampaignRecipient;
use App\Modules\Notifications\Support\Notifier;
use App\Support\CompanyContext;
use App\Support\Enums\CampaignStatus;
use App\Support\Enums\RecipientStatus;
use Carbon\CarbonImmutable;

/**
 * Dipanggil tiap menit oleh scheduler: memulai campaign yang waktunya tiba, lalu melepas penerima
 * ke antrean sebesar sisa kuota harian sales dan batas per menit. Sisanya menunggu hari berikutnya.
 */
final class CampaignDispatcher
{
    public function __construct(private readonly CompanyContext $context, private readonly Notifier $notifier) {}

    /**
     * @return int jumlah penerima yang dilepas ke antrean
     */
    public function run(?\DateTimeInterface $now = null): int
    {
        $now = CarbonImmutable::instance($now ?? now());

        if (! $this->insideSendWindow($now)) {
            return 0;
        }

        $dispatched = 0;

        $campaigns = $this->context->unscoped(fn () => Campaign::query()
            ->whereIn('status', [CampaignStatus::Scheduled->value, CampaignStatus::Sending->value])
            ->where(fn ($q) => $q->whereNull('scheduled_at')->orWhere('scheduled_at', '<=', $now))
            ->orderBy('scheduled_at')->orderBy('id')->get());

        foreach ($campaigns as $campaign) {
            $dispatched += $this->context->using($campaign->company_id, fn () => $this->process($campaign, $now));
        }

        return $dispatched;
    }

    private function process(Campaign $campaign, CarbonImmutable $now): int
    {
        if ($campaign->status === CampaignStatus::Scheduled) {
            $campaign->forceFill(['status' => CampaignStatus::Sending, 'started_at' => $now])->save();
        }

        // Penerima yang tersangkut di antrean (worker mati) dikembalikan agar dicoba lagi.
        $campaign->recipients()->where('status', RecipientStatus::Queued->value)->where('queued_at', '<', $now->subMinutes(30))
            ->update(['status' => RecipientStatus::Pending->value, 'queued_at' => null]);

        $take = min((int) config('crm.campaign.batch_per_minute'), $this->remainingQuota($campaign, $now));
        $released = 0;

        if ($take > 0) {
            $batch = $campaign->recipients()->where('status', RecipientStatus::Pending->value)->orderBy('id')->limit($take)->get();

            foreach ($batch as $recipient) {
                $recipient->forceFill(['status' => RecipientStatus::Queued, 'queued_at' => $now])->save();
                SendCampaignRecipient::dispatch($campaign->company_id, $recipient->getKey());
                $released++;
            }
        }

        $open = $campaign->recipients()->whereIn('status', [RecipientStatus::Pending->value, RecipientStatus::Queued->value])->exists();

        if (! $open) {
            $campaign->forceFill(['status' => CampaignStatus::Completed, 'completed_at' => $now])->save();

            $stats = $campaign->recipients()->selectRaw('status, count(*) as n')->groupBy('status')->pluck('n', 'status');
            $this->notifier->send($campaign->owner()->first(), 'campaign_done', 'Campaign selesai dikirim', $campaign->name.' · '.($stats['sent'] ?? 0).' terkirim, '.($stats['failed'] ?? 0).' gagal', '/campaigns/'.$campaign->getKey());
        }

        return $released;
    }

    /**
     * Kuota harian per sales per kanal, dihitung dari seluruh campaign miliknya hari ini.
     */
    public function remainingQuota(Campaign $campaign, ?\DateTimeInterface $now = null): int
    {
        $cap = (int) (config('crm.campaign.daily_cap')[$campaign->channel->value] ?? 0);
        $start = CarbonImmutable::instance($now ?? now())->startOfDay();

        $used = CampaignRecipient::query()
            ->whereHas('campaign', fn ($q) => $q->where('owner_id', $campaign->owner_id)->where('channel', $campaign->channel->value))
            ->where(fn ($q) => $q->where('sent_at', '>=', $start)->orWhere(fn ($q) => $q->where('status', RecipientStatus::Queued->value)->where('queued_at', '>=', $start)))
            ->count();

        return max(0, $cap - $used);
    }

    private function insideSendWindow(CarbonImmutable $now): bool
    {
        [$from, $to] = config('crm.campaign.send_window');
        $local = $now->setTimezone(config('app.timezone'));

        return $local->format('H:i') >= $from && $local->format('H:i') < $to;
    }
}
