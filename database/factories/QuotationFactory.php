<?php

namespace Database\Factories;

use App\Modules\Customers\Models\Customer;
use App\Modules\Quotations\Models\Quotation;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * Hanya kerangka; angka dan item diisi lewat SaveQuotation di tes.
 *
 * @extends Factory<Quotation>
 */
class QuotationFactory extends Factory
{
    protected $model = Quotation::class;

    public function definition(): array
    {
        return [
            'customer_id' => Customer::factory(),
            'title' => 'Penawaran '.fake()->city(),
            'number' => 'TEST/'.Str::upper(Str::random(8)),
            'valid_until' => now()->addDays(14)->toDateString(),
        ];
    }
}
