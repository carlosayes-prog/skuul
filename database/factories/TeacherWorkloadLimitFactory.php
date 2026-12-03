<?php

namespace Database\Factories;

use App\Models\TeacherWorkloadLimit;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<TeacherWorkloadLimit>
 */
class TeacherWorkloadLimitFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'user_id' => User::factory(),
            'max_periods_per_day' => 6,
            'max_periods_per_week' => 25,
        ];
    }
}
