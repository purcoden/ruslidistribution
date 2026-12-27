<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    /**
     * ANA Furniture and ANA Shop start with ANA Food's points and free delivery distance. What staff already set there stays.
     */
    public function up(): void
    {
        $food = DB::table('companies')->where('code', 'FOOD')->first();
        if (! $food) {
            return;
        }

        foreach (DB::table('companies')->whereIn('code', ['FURN', 'SHOP'])->get() as $company) {
            $values = [];
            if ($company->points_per_dollar === null) {
                foreach (['points_signup', 'points_earn', 'points_per_dollar', 'points_min_redeem', 'points_max_percent'] as $field) {
                    $values[$field] = $food->{$field};
                }
            } elseif ((float) $company->points_earn === 0.0) {
                $values['points_earn'] = $food->points_earn;
            }

            // Cartons aren't copied: five small items would make a delivery free in a retail shop.
            if ($company->free_delivery_km === null && $company->free_delivery_min_qty === null && $company->free_delivery_over === null) {
                $values['free_delivery_km'] = $food->free_delivery_km;
            }
            // Where distances are measured from, unless the company has an address of its own.
            if ($company->delivery_from_postcode === null && $company->postcode === null) {
                $values['delivery_from_suburb'] = $food->delivery_from_postcode ? $food->delivery_from_suburb : $food->suburb;
                $values['delivery_from_postcode'] = $food->delivery_from_postcode ?? $food->postcode;
            }
            if ($values) {
                DB::table('companies')->where('id', $company->id)->update($values);
            }
        }
    }

    public function down(): void
    {
        // Starting values only; staff may have changed them since.
    }
};
