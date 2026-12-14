<?php

namespace Database\Factories;

use App\Modules\Tasks\Models\Task;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Task>
 */
class TaskFactory extends Factory
{
    protected $model = Task::class;

    public function definition(): array
    {
        return [
            'type' => 'call',
            'title' => fake()->sentence(4),
            'due_at' => now()->addDay(),
            'priority' => 'medium',
        ];
    }
}
