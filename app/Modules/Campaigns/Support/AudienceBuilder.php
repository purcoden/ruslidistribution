<?php

namespace App\Modules\Campaigns\Support;

use App\Models\User;
use App\Modules\Campaigns\Models\Suppression;
use App\Modules\Customers\Models\Customer;
use App\Support\Enums\CampaignChannel;

/**
 * Menyusun daftar penerima dari filter: hanya customer yang boleh dilihat pemilik campaign,
 * PIC aktif yang punya alamat valid untuk kanalnya, tanpa duplikat dan tanpa yang berhenti berlangganan.
 */
final class AudienceBuilder
{
    /**
     * @param  array<string, mixed>  $filters  tier[], status[], industry, city, branch_id
     * @return list<array{customer_id: int, contact_id: int, address: string, name: string}>
     */
    public function build(User $owner, CampaignChannel $channel, array $filters, ?int $limit = null): array
    {
        $limit ??= (int) config('crm.campaign.max_audience');
        $blocked = Suppression::query()->where('channel', $channel->value)->pluck('address')->flip();

        $customers = Customer::query()
            ->visibleTo($owner)
            ->when(! empty($filters['tier']), fn ($q) => $q->whereIn('tier', (array) $filters['tier']))
            ->when(! empty($filters['status']), fn ($q) => $q->whereIn('status', (array) $filters['status']))
            ->when(filled($filters['industry'] ?? null), fn ($q) => $q->where('industry', $filters['industry']))
            ->when(filled($filters['city'] ?? null), fn ($q) => $q->where('city', $filters['city']))
            ->when(filled($filters['branch_id'] ?? null), fn ($q) => $q->where('branch_id', $filters['branch_id']))
            ->with(['contacts' => fn ($q) => $q->where('active', true)->orderByDesc('is_primary')->orderBy('id')])
            ->orderBy('id');

        $rows = [];
        $seen = [];

        foreach ($customers->lazyById(500) as $customer) {
            foreach ($customer->contacts as $contact) {
                $address = $channel === CampaignChannel::Email
                    ? ($contact->email && filter_var($contact->email, FILTER_VALIDATE_EMAIL) ? mb_strtolower($contact->email) : null)
                    : $contact->whatsapp_e164;

                if ($address === null || isset($seen[$address]) || isset($blocked[Suppression::normalise($channel->value, $address)])) {
                    continue;
                }

                $seen[$address] = true;
                $rows[] = ['customer_id' => $customer->getKey(), 'contact_id' => $contact->getKey(), 'address' => $address, 'name' => $contact->name];

                if (count($rows) >= $limit) {
                    return $rows;
                }
            }
        }

        return $rows;
    }
}
