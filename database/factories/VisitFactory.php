<?php

namespace Database\Factories;

use App\Modules\Customers\Models\Customer;
use App\Modules\Visits\Models\Visit;
use App\Support\Enums\VisitApproval;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Visit>
 */
class VisitFactory extends Factory
{
    protected $model = Visit::class;

    public function definition(): array
    {
        return [
            'customer_id' => Customer::factory(),
            'user_id' => null,
            'scheduled_at' => now()->setTime(10, 0),
            'purpose' => 'Perkenalan layanan',
            'approval' => VisitApproval::Approved,
        ];
    }
}
