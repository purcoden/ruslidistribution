<?php

namespace App\Modules\Campaigns\Support;

use App\Modules\Campaigns\Models\CampaignRecipient;
use App\Modules\Campaigns\Models\Suppression;
use App\Modules\Campaigns\Models\WaMessage;
use App\Modules\Campaigns\Models\WaNumber;
use App\Modules\Customers\Models\Contact;
use App\Modules\Notifications\Support\Notifier;
use App\Modules\Tasks\Models\Interaction;
use App\Support\CompanyContext;
use App\Support\Enums\InteractionKind;
use App\Support\Enums\RecipientStatus;
use App\Support\PhoneNumber;
use Carbon\CarbonImmutable;

/**
 * Memproses webhook Meta: status pengiriman (sent/delivered/read/failed) dan pesan masuk (balasan, STOP).
 * Perusahaan ditentukan dari phone_number_id, bukan dari isi pesan.
 */
final class WhatsAppWebhookHandler
{
    public function __construct(private readonly CompanyContext $context, private readonly Notifier $notifier) {}

    /**
     * @param  array<string, mixed>  $payload
     */
    public function handle(array $payload): void
    {
        foreach ((array) ($payload['entry'] ?? []) as $entry) {
            foreach ((array) ($entry['changes'] ?? []) as $change) {
                $value = (array) ($change['value'] ?? []);
                $phoneNumberId = (string) ($value['metadata']['phone_number_id'] ?? '');

                $number = $this->context->unscoped(fn () => WaNumber::query()->where('phone_number_id', $phoneNumberId)->first());

                if ($number === null) {
                    continue;
                }

                $this->context->using($number->company_id, function () use ($value, $number): void {
                    foreach ((array) ($value['statuses'] ?? []) as $status) {
                        $this->applyStatus((array) $status);
                    }
                    foreach ((array) ($value['messages'] ?? []) as $message) {
                        $this->applyMessage((array) $message, $number);
                    }
                });
            }
        }
    }

    /**
     * @param  array<string, mixed>  $status
     */
    private function applyStatus(array $status): void
    {
        $recipient = CampaignRecipient::query()->where('provider_message_id', (string) ($status['id'] ?? ''))->first();

        if (! $recipient) {
            return;
        }

        $at = isset($status['timestamp']) ? CarbonImmutable::createFromTimestamp((int) $status['timestamp']) : now();

        match ($status['status'] ?? null) {
            'sent' => $recipient->advanceTo(RecipientStatus::Sent, $at),
            'delivered' => $recipient->advanceTo(RecipientStatus::Delivered, $at),
            'read' => $recipient->advanceTo(RecipientStatus::Read, $at),
            'failed' => $recipient->forceFill([
                'status' => RecipientStatus::Failed,
                'error' => mb_substr((string) ($status['errors'][0]['title'] ?? 'Pengiriman gagal.'), 0, 240),
            ])->save(),
            default => null,
        };
    }

    /**
     * @param  array<string, mixed>  $message
     */
    private function applyMessage(array $message, WaNumber $number): void
    {
        $from = PhoneNumber::normalize('+'.preg_replace('/\D+/', '', (string) ($message['from'] ?? '')));
        $id = (string) ($message['id'] ?? '');

        if ($from === null || $id === '' || WaMessage::query()->where('wa_message_id', $id)->exists()) {
            return;
        }

        $body = (string) ($message['text']['body'] ?? '['.($message['type'] ?? 'pesan').']');
        $at = isset($message['timestamp']) ? CarbonImmutable::createFromTimestamp((int) $message['timestamp']) : now();
        $contact = Contact::query()->where('whatsapp_e164', $from)->orderByDesc('is_primary')->first();

        WaMessage::query()->create([
            'wa_number_id' => $number->getKey(),
            'customer_id' => $contact?->customer_id,
            'contact_id' => $contact?->getKey(),
            'from_e164' => $from,
            'body' => mb_substr($body, 0, 4000),
            'wa_message_id' => $id,
            'received_at' => $at,
        ]);

        $recipient = CampaignRecipient::query()
            ->where('address', $from)->whereNull('replied_at')
            ->where('sent_at', '>=', $at->subDays((int) config('crm.campaign.reply_window_days')))
            ->whereHas('campaign', fn ($q) => $q->where('channel', 'whatsapp'))
            ->latest('sent_at')->first();

        $recipient?->advanceTo(RecipientStatus::Replied, $at);

        $this->notifier->send(
            $number->user()->first() ?? $contact?->customer()->first()?->owner()->first(),
            'wa_reply', 'Balasan WhatsApp dari '.($contact?->name ?? '+'.$from), mb_substr($body, 0, 120), '/wa-inbox',
        );

        if ($contact && $contact->customer_id) {
            (new Interaction([
                'customer_id' => $contact->customer_id,
                'user_id' => $number->user_id,
                'kind' => InteractionKind::WhatsApp,
                'direction' => 'in',
                'summary' => mb_substr($body, 0, 500),
                'occurred_at' => $at,
            ]))->save();
        }

        if ($this->isStopRequest($body)) {
            Suppression::add('whatsapp', $from, 'stop');
            CampaignRecipient::query()->where('address', $from)->whereIn('status', [RecipientStatus::Pending->value, RecipientStatus::Queued->value])
                ->update(['status' => RecipientStatus::Skipped->value, 'error' => 'Penerima membalas STOP.']);
        }
    }

    private function isStopRequest(string $body): bool
    {
        $text = mb_strtolower(trim($body));

        return in_array($text, config('crm.campaign.stop_keywords'), true);
    }
}
