<?php

namespace Database\Factories;

use App\Enums\TeacherSelectionMode;
use App\Enums\TimetableGenerationStatus;
use App\Models\AcademicPeriod;
use App\Models\TimetableGenerationRun;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<TimetableGenerationRun>
 */
class TimetableGenerationRunFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'academic_period_id' => AcademicPeriod::factory(),
            'teacher_mode' => TeacherSelectionMode::FixedAssignments,
            'status' => TimetableGenerationStatus::Succeeded,
            'solver_status' => 'optimal',
            'time_limit_seconds' => 30,
            'metrics' => [],
            'diagnostics' => [],
            'timetable_ids' => [],
        ];
    }
}
