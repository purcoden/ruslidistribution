<?php

namespace App\Modules\Campaigns\Support;

use App\Modules\Campaigns\Models\Campaign;
use App\Modules\Campaigns\Models\CampaignRecipient;
use App\Modules\Campaigns\Models\WaNumber;
use App\Modules\Organization\Models\Company;
use Illuminate\Support\Str;

/**
 * Mengganti {{nama}}, {{perusahaan}}, {{sales}}, {{company}} dan menyiapkan isi email yang aman.
 */
final class Personalizer
{
    public const TOKENS = ['{{nama}}' => 'Nama PIC', '{{perusahaan}}' => 'Nama customer', '{{sales}}' => 'Nama sales', '{{company}}' => 'Nama perusahaan Bina Group'];

    /**
     * @param  array{nama: string, perusahaan: string, sales: string, company: string}  $values
     */
    public function apply(string $text, array $values): string
    {
        return strtr($text, [
            '{{nama}}' => $values['nama'], '{{perusahaan}}' => $values['perusahaan'],
            '{{sales}}' => $values['sales'], '{{company}}' => $values['company'],
        ]);
    }

    /**
     * @return array<string, string>
     */
    public function valuesFor(CampaignRecipient $recipient, Campaign $campaign, Company $company): array
    {
        return [
            'nama' => $recipient->name,
            'perusahaan' => $recipient->customer()->first()?->name ?? '',
            'sales' => $campaign->owner()->first()?->name ?? '',
            'company' => $company->name,
            'telepon' => (string) ($campaign->owner()->first()?->phone ?? ''),
            'wa' => (string) (WaNumber::query()->where('user_id', $campaign->owner_id)->where('active', true)->value('display_phone') ?? ''),
        ];
    }

    /**
     * Isi email: Markdown ringan (tebal, daftar, tautan) tanpa HTML mentah.
     */
    public function html(string $text): string
    {
        return Str::markdown($text, ['html_input' => 'strip', 'allow_unsafe_links' => false]);
    }

    public function subjectFor(Campaign $campaign, int $index, array $values): string
    {
        $variants = array_values(array_filter($campaign->subject_variants ?? [], 'filled'));

        return $this->apply($variants[$index % max(count($variants), 1)] ?? '', $values);
    }
}
