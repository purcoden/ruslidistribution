<?php

namespace Database\Factories;

use App\Modules\Campaigns\Models\Campaign;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Campaign>
 */
class CampaignFactory extends Factory
{
    protected $model = Campaign::class;

    public function definition(): array
    {
        return [
            'name' => 'Promo '.fake()->word(),
            'channel' => 'email',
            'subject_variants' => ['Halo {{nama}}, penawaran dari {{company}}'],
            'body' => "Yth. {{nama}},\n\nKami **{{company}}** menawarkan layanan freight untuk {{perusahaan}}.",
            'audience' => [],
        ];
    }
}
