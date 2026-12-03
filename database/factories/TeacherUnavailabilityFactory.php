<?php

namespace Database\Factories;

use App\Models\TeacherUnavailability;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<TeacherUnavailability>
 */
class TeacherUnavailabilityFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * Weekday 1 is Monday, as the weekdays table is seeded. With no block the
     * teacher cannot teach that whole day.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'user_id' => User::factory(),
            'weekday_id' => 1,
            'timetable_block_id' => null,
        ];
    }
}
