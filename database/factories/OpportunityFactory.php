<?php

namespace Database\Factories;

use App\Modules\Customers\Models\Customer;
use App\Modules\Pipeline\Models\Opportunity;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Opportunity>
 */
class OpportunityFactory extends Factory
{
    protected $model = Opportunity::class;

    public function definition(): array
    {
        return [
            'customer_id' => Customer::factory(),
            'title' => 'FCL 40ft '.fake()->city(),
            'service_types' => ['ocean_fcl'],
            'est_value_idr' => fake()->numberBetween(50, 900) * 1_000_000,
        ];
    }
}
