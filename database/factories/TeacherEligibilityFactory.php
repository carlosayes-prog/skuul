<?php

namespace Database\Factories;

use App\Models\Subject;
use App\Models\TeacherEligibility;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<TeacherEligibility>
 */
class TeacherEligibilityFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * With no academic level the teacher is cleared at every level.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'user_id' => User::factory(),
            'subject_id' => Subject::factory(),
            'academic_level_id' => null,
        ];
    }
}
