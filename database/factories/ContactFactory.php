<?php

namespace Database\Factories;

use App\Modules\Customers\Models\Contact;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Contact>
 */
class ContactFactory extends Factory
{
    protected $model = Contact::class;

    public function definition(): array
    {
        return [
            'name' => fake()->name(),
            'job_title' => fake()->jobTitle(),
            'phone_e164' => '0812'.fake()->unique()->numerify('########'),
            'email' => fake()->unique()->safeEmail(),
        ];
    }
}
