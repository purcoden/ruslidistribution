<?php

namespace App\Modules\Campaigns\Actions;

use App\Models\User;
use App\Modules\Campaigns\Models\Suppression;
use App\Modules\Campaigns\Models\WaMessage;
use App\Modules\Campaigns\Support\CampaignRuleException;
use App\Modules\Campaigns\Support\WhatsAppException;
use App\Modules\Campaigns\Support\WhatsAppGateway;
use App\Modules\Tasks\Models\Interaction;
use App\Support\Enums\InteractionKind;

/**
 * Balasan teks bebas dari sales ke customer. WhatsApp hanya mengizinkannya dalam 24 jam
 * sejak pesan terakhir customer; di luar itu harus lewat template (campaign).
 */
final class SendWaReply
{
    public const WINDOW_HOURS = 24;

    public function __construct(private readonly WhatsAppGateway $gateway) {}

    /**
     * @throws CampaignRuleException
     */
    public function handle(WaMessage $inbound, User $actor, string $body): WaMessage
    {
        $body = trim($body);

        if ($body === '') {
            throw new CampaignRuleException('Tulis pesan balasan.', 'body');
        }

        $number = $inbound->waNumber()->first();

        if (! $number || ! $number->active) {
            throw new CampaignRuleException('Nomor WhatsApp pengirim tidak aktif.');
        }

        if (Suppression::blocks('whatsapp', $inbound->from_e164)) {
            throw new CampaignRuleException('Nomor ini meminta berhenti (STOP), jadi tidak boleh dikirimi pesan.');
        }

        $lastIn = WaMessage::query()->where('wa_number_id', $number->getKey())->where('from_e164', $inbound->from_e164)->where('direction', 'in')->max('received_at');

        if ($lastIn === null || now()->diffInHours($lastIn, true) >= self::WINDOW_HOURS) {
            throw new CampaignRuleException('Jendela balasan 24 jam sudah lewat. WhatsApp hanya mengizinkan template untuk memulai percakapan lagi.');
        }

        try {
            $providerId = $this->gateway->sendText($number, $inbound->from_e164, $body);
        } catch (WhatsAppException $e) {
            throw new CampaignRuleException($e->getMessage());
        }

        $out = new WaMessage([
            'wa_number_id' => $number->getKey(), 'direction' => 'out', 'sent_by' => $actor->getKey(),
            'customer_id' => $inbound->customer_id, 'contact_id' => $inbound->contact_id,
            'from_e164' => $inbound->from_e164, 'body' => mb_substr($body, 0, 4000), 'wa_message_id' => $providerId, 'received_at' => now(),
        ]);
        $out->forceFill(['handled_at' => now()])->save();

        $inbound->forceFill(['handled_at' => $inbound->handled_at ?? now()])->save();

        if ($inbound->customer_id) {
            (new Interaction([
                'customer_id' => $inbound->customer_id, 'user_id' => $actor->getKey(), 'kind' => InteractionKind::WhatsApp,
                'direction' => 'out', 'summary' => mb_substr($body, 0, 500), 'occurred_at' => now(),
            ]))->save();
        }

        return $out;
    }
}
