<?php

namespace Database\Seeders;

use App\Modules\Organization\Models\Company;
use Illuminate\Database\Seeder;

/**
 * Unit usaha di bawah perusahaan induk (config/group.php).
 */
class CompanySeeder extends Seeder
{
    /** @var array<string, array{name: string, logo: string}> */
    private const COMPANIES = [
        'SHOP' => ['name' => 'ANA Shop', 'logo' => 'images/brand/ana-shop.png'],
        'FOOD' => ['name' => 'ANA Food', 'logo' => 'images/brand/ana-food.png'],
        'FURN' => ['name' => 'ANA Furniture', 'logo' => 'images/brand/ana-furniture.png'],
    ];

    public function run(): void
    {
        foreach (self::COMPANIES as $code => $data) {
            Company::query()->updateOrCreate(['code' => $code], [
                'name' => $data['name'],
                'logo_path' => $data['logo'],
                'active' => true,
            ]);
        }
    }
}
