<?php

namespace Database\Seeders;

use App\Modules\Organization\Models\Branch;
use App\Modules\Organization\Models\Company;
use App\Support\CompanyContext;
use Illuminate\Database\Seeder;

class CompanySeeder extends Seeder
{
    /**
     * @var array<string, array{name: string, logo: string, margin: float, branches: array<string, string>}>
     */
    private const COMPANIES = [
        'BGT' => [
            'name' => 'PT Bina Global Transport',
            'logo' => 'images/logos/bgt.png',
            'margin' => 10,
            'branches' => ['JKT' => 'Jakarta', 'SBY' => 'Surabaya', 'SMG' => 'Semarang', 'MDN' => 'Medan'],
        ],
        'BNX' => [
            'name' => 'PT Binex Logistic',
            'logo' => 'images/logos/bnx.png',
            'margin' => 10,
            'branches' => ['JKT' => 'Jakarta', 'SBY' => 'Surabaya'],
        ],
        'TTL' => [
            'name' => 'PT Total Trans Logistik',
            'logo' => 'images/logos/ttl.png',
            'margin' => 12,
            'branches' => ['JKT' => 'Jakarta', 'SMG' => 'Semarang'],
        ],
    ];

    public function run(CompanyContext $context): void
    {
        foreach (self::COMPANIES as $code => $data) {
            $company = Company::query()->updateOrCreate(['code' => $code], [
                'name' => $data['name'],
                'logo_path' => $data['logo'],
                'quote_prefix' => "QT/{$code}",
                'min_margin_pct' => $data['margin'],
                'active' => true,
            ]);

            $context->using($company, function () use ($data): void {
                foreach ($data['branches'] as $branchCode => $branchName) {
                    Branch::query()->updateOrCreate(
                        ['code' => $branchCode],
                        ['name' => $branchName, 'active' => true],
                    );
                }
            });
        }
    }
}
