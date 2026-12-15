<?php

namespace Database\Seeders;

use App\Modules\Organization\Models\Company;
use Illuminate\Database\Seeder;

/**
 * Businesses under the parent company (config/group.php). Existing companies are left alone,
 * so names and settings changed in the app survive re-seeding.
 */
class CompanySeeder extends Seeder
{
    /** @var array<string, array{name: string, logo: string, prices_include_gst: bool, track_expiry: bool}> */
    private const COMPANIES = [
        'SHOP' => ['name' => 'ANA Shop', 'logo' => 'images/brand/ana-shop.png', 'prices_include_gst' => true, 'track_expiry' => true],
        // Trade price lists are usually quoted ex-GST.
        'FOOD' => ['name' => 'ANA Food', 'logo' => 'images/brand/ana-food.png', 'prices_include_gst' => false, 'track_expiry' => true],
        'FURN' => ['name' => 'ANA Furniture', 'logo' => 'images/brand/ana-furniture.png', 'prices_include_gst' => true, 'track_expiry' => false],
    ];

    public function run(): void
    {
        foreach (self::COMPANIES as $code => $data) {
            Company::query()->firstOrCreate(['code' => $code], [
                'name' => $data['name'],
                'logo_path' => $data['logo'],
                'active' => true,
                'gst_registered' => true,
                'prices_include_gst' => $data['prices_include_gst'],
                'track_expiry_default' => $data['track_expiry'],
            ]);
        }
    }
}
