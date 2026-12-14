<?php

namespace App\Modules\Campaigns\Actions;

use App\Models\User;
use App\Modules\Campaigns\Models\Campaign;
use App\Modules\Campaigns\Models\WaNumber;
use App\Modules\Campaigns\Support\CampaignRuleException;
use App\Modules\Campaigns\Support\EmailBlocks;
use App\Modules\Organization\Support\Access;
use App\Modules\Organization\Support\AccessLevel;
use App\Support\Enums\CampaignChannel;

final class SaveCampaign
{
    public function __construct(private readonly Access $access) {}

    /**
     * @param  array<string, mixed>  $input
     *
     * @throws CampaignRuleException
     */
    public function handle(User $actor, array $input, ?Campaign $existing = null): Campaign
    {
        if ($existing && ! $existing->isEditable()) {
            if (! $existing->canEditContent()) {
                throw new CampaignRuleException($existing->contentLockAt() !== null
                    ? 'Isi email terkunci sejak '.$existing->contentLockAt()->translatedFormat('j M H.i').' (1 jam sebelum waktu kirim).'
                    : 'Campaign hanya bisa diubah selagi berstatus draft.');
            }

            // Terjadwal: hanya isi yang boleh berubah; audiens sudah dibekukan.
            $variants = array_values(array_filter(array_map('trim', (array) ($input['subject_variants'] ?? [])), 'strlen'));
            $existing->fill([
                'name' => $input['name'], 'subject_variants' => $variants, 'preheader' => filled($input['preheader'] ?? null) ? $input['preheader'] : null,
                'blocks' => isset($input['blocks']) ? (EmailBlocks::normalize((array) $input['blocks']) ?: null) : null, 'body' => $input['body'] ?? null,
            ])->save();

            return $existing;
        }

        $channel = CampaignChannel::from($input['channel']);
        $waNumberId = null;

        if ($channel === CampaignChannel::WhatsApp) {
            $number = WaNumber::query()->where('active', true)->find($input['wa_number_id'] ?? 0);
            $ownerId = $existing?->owner_id ?? $actor->getKey();

            if (! $number || ($this->access->levelFor($actor) === AccessLevel::Own && (int) $number->user_id !== (int) $ownerId)) {
                throw new CampaignRuleException('Pilih nomor WhatsApp milik Anda yang aktif.', 'wa_number_id');
            }

            $waNumberId = $number->getKey();
        }

        $variants = array_values(array_filter(array_map('trim', (array) ($input['subject_variants'] ?? [])), 'strlen'));

        $campaign = $existing ?? new Campaign;
        $campaign->fill([
            'branch_id' => $existing?->branch_id ?? $this->access->membership($actor)?->branch_id,
            'owner_id' => $existing?->owner_id ?? $actor->getKey(),
            'name' => $input['name'],
            'channel' => $channel,
            'subject_variants' => $channel === CampaignChannel::Email ? $variants : null,
            'preheader' => $channel === CampaignChannel::Email ? (filled($input['preheader'] ?? null) ? $input['preheader'] : null) : null,
            'blocks' => $channel === CampaignChannel::Email && isset($input['blocks']) ? (EmailBlocks::normalize((array) $input['blocks']) ?: null) : null,
            'body' => $channel === CampaignChannel::Email ? ($input['body'] ?? null) : null,
            'wa_number_id' => $waNumberId,
            'wa_template' => $channel === CampaignChannel::WhatsApp ? ($input['wa_template'] ?? null) : null,
            'wa_language' => $channel === CampaignChannel::WhatsApp ? ($input['wa_language'] ?? 'id') : null,
            'wa_params' => $channel === CampaignChannel::WhatsApp ? array_values(array_filter(array_map('trim', (array) ($input['wa_params'] ?? [])), 'strlen')) : null,
            'audience' => array_filter((array) ($input['audience'] ?? []), fn ($v) => $v !== null && $v !== '' && $v !== []),
        ])->save();

        return $campaign;
    }
}
