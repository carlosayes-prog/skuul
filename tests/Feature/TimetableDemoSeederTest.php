<?php

namespace Tests\Feature;

use App\Enums\TeacherSelectionMode;
use App\Models\AcademicPeriod;
use App\Models\School;
use App\Models\TeacherEligibility;
use App\Models\TeacherUnavailability;
use App\Models\TeacherWorkloadLimit;
use App\Models\TimetableBlock;
use App\Services\Timetable\Generation\TimetableProblemBuilder;
use Database\Seeders\DemoSchoolSeeder;
use Database\Seeders\TimetableDemoSeeder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * The timetable demo data leaves the demo school ready to generate drafts.
 */
class TimetableDemoSeederTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Model::unguarded(fn () => $this->seed(DemoSchoolSeeder::class));
        $this->seed(TimetableDemoSeeder::class);
    }

    public function test_the_school_day_has_eight_periods_and_two_breaks(): void
    {
        $this->assertSame(8, TimetableBlock::query()->where('kind', 'lesson')->count());
        $this->assertSame(2, TimetableBlock::query()->where('kind', 'recess')->count());
    }

    public function test_running_it_twice_changes_nothing(): void
    {
        $counts = fn (): array => [
            TimetableBlock::query()->count(),
            TeacherEligibility::query()->count(),
            TeacherWorkloadLimit::query()->count(),
            TeacherUnavailability::query()->count(),
        ];

        $before = $counts();
        $this->seed(TimetableDemoSeeder::class);

        $this->assertSame($before, $counts());
    }

    public function test_every_teacher_mode_builds_a_problem_for_the_demo_sections(): void
    {
        $school = School::query()->where('name', TimetableDemoSeeder::CAMPUS)->firstOrFail();
        $period = AcademicPeriod::query()->findOrFail($school->academic_period_id);

        foreach (TeacherSelectionMode::cases() as $mode) {
            $problem = app(TimetableProblemBuilder::class)->build($period, $mode);

            $this->assertFalse($problem->isEmpty(), $mode->value);
            $this->assertGreaterThanOrEqual(8, count($problem->payload['groups']), $mode->value);
            $this->assertGreaterThanOrEqual(56, count($problem->payload['requirements']), $mode->value);
        }
    }
}
