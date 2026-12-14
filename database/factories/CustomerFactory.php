<?php

namespace Database\Factories;

use App\Modules\Customers\Models\Customer;
use App\Support\Enums\CustomerStatus;
use App\Support\Enums\EntityType;
use App\Support\Enums\Tier;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Customer>
 */
class CustomerFactory extends Factory
{
    protected $model = Customer::class;

    public function definition(): array
    {
        return [
            'entity_type' => EntityType::Company,
            'name' => 'PT '.fake()->unique()->company(),
            'industry' => fake()->randomElement(['Manufaktur', 'Trading', 'Exim']),
            'tier' => fake()->randomElement(Tier::cases()),
            'city' => fake()->city(),
            'status' => CustomerStatus::Prospect,
        ];
    }
}
