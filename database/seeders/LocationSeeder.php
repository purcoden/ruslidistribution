<?php

namespace Database\Seeders;

use App\Modules\Inventory\Models\Location;
use App\Modules\Organization\Models\Company;
use Illuminate\Database\Seeder;

/**
 * The locations from the spec: the shared warehouse (all companies), the ANA Shop store and the
 * ANA Furniture showroom. Safe to run again: existing locations are left as they are.
 */
class LocationSeeder extends Seeder
{
    private const LOCATIONS = [
        'WH' => ['Shared warehouse', 'warehouse', null],
        'SHOP' => ['ANA Shop store', 'store', ['SHOP']],
        'SHOWROOM' => ['ANA Furniture showroom', 'showroom', ['FURN']],
    ];

    public function run(): void
    {
        $companies = Company::query()->pluck('id', 'code');

        if ($companies->isEmpty()) {
            return;
        }

        foreach (self::LOCATIONS as $code => [$name, $type, $for]) {
            $location = Location::query()->firstOrCreate(['code' => $code], ['name' => $name, 'type' => $type]);

            if ($location->wasRecentlyCreated) {
                $location->companies()->sync($companies->only($for ?? $companies->keys()->all())->values());
            }
        }
    }
}
