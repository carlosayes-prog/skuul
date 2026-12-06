<?php

namespace Tests\Feature;

use App\Actions\Curriculum\AssignTeacher;
use App\Actions\Timetable\GenerateTimetables;
use App\Enums\AcademicStructureStatus;
use App\Enums\AuditAction;
use App\Enums\CourseOfferingStatus;
use App\Enums\Role;
use App\Enums\TeacherSelectionMode;
use App\Enums\TimetableBlockKind;
use App\Enums\TimetableGenerationStatus;
use App\Enums\TimetableStatus;
use App\Exceptions\TimetableSolverException;
use App\Models\Installation;
use App\Models\AcademicCycleSection;
use App\Models\AcademicPeriod;
use App\Models\AuditEvent;
use App\Models\CourseOffering;
use App\Models\Subject;
use App\Models\TeacherEligibility;
use App\Models\TeacherUnavailability;
use App\Models\TeachingAssignment;
use App\Models\Timetable;
use App\Models\TimetableBlock;
use App\Models\TimetableGenerationRun;
use App\Models\User;
use App\Services\Timetable\Generation\TimetableProblemBuilder;
use App\Traits\FeatureTestTrait;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/**
 * The generator turns the school's rules into a problem and the answer into drafts.
 */
class TimetableGenerationTest extends TestCase
{
    use FeatureTestTrait;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Installation::withoutGlobalScopes()->update(['locale' => 'en']);
    }

    public function test_the_problem_holds_blocks_groups_and_the_assigned_teacher(): void
    {
        [$period, $section, $offering, $teacher] = $this->scenario();
        $block = $this->lessonBlock('08:00', '08:45');
        $this->recessBlock('08:45', '09:00');

        $problem = app(TimetableProblemBuilder::class)->build($period, TeacherSelectionMode::FixedAssignments);

        $this->assertFalse($problem->isEmpty());
        $this->assertSame(["b{$block->id}"], $problem->payload['groups'][0]['block_ids']);
        $this->assertSame('break', $problem->payload['blocks'][1]['kind']);
        $this->assertSame(["u{$teacher->id}"], $problem->payload['requirements'][0]['teacher_ids']);
        $this->assertSame("o{$offering->id}", $problem->payload['requirements'][0]['teacher_key']);
        $this->assertSame("g{$section->id}", $problem->payload['requirements'][0]['group_id']);
    }

    public function test_an_offering_without_a_lead_teacher_is_left_out_in_fixed_mode(): void
    {
        [$period, , $offering] = $this->scenario(assign: false);
        $this->lessonBlock('08:00', '08:45');

        $problem = app(TimetableProblemBuilder::class)->build($period, TeacherSelectionMode::FixedAssignments);

        $this->assertTrue($problem->isEmpty());
        $this->assertStringContainsString('has no lead teacher', implode(' ', $problem->warnings));
        $this->assertNotNull($offering);
    }

    public function test_an_offering_with_two_lead_teachers_offers_both_instead_of_being_left_out(): void
    {
        [$period, , $offering] = $this->scenario(assign: false);
        $this->lessonBlock('08:00', '08:45');
        $first = $this->teacher();
        $second = $this->teacher();
        app(AssignTeacher::class)->assign($offering, $first);
        app(AssignTeacher::class)->assign($offering, $second);

        foreach ([TeacherSelectionMode::FixedAssignments, TeacherSelectionMode::AssignedThenEligible] as $mode) {
            $problem = app(TimetableProblemBuilder::class)->build($period, $mode);

            $this->assertEqualsCanonicalizing(
                ["u{$first->id}", "u{$second->id}"],
                $problem->payload['requirements'][0]['teacher_ids'],
                $mode->value,
            );
            $this->assertSame([], $problem->warnings, $mode->value);
        }
    }

    public function test_eligible_mode_offers_every_cleared_teacher(): void
    {
        [$period, , $offering] = $this->scenario(assign: false);
        $this->lessonBlock('08:00', '08:45');
        $first = $this->teacher();
        $second = $this->teacher();
        $outsider = $this->teacher();

        foreach ([$first, $second] as $teacher) {
            TeacherEligibility::factory()->create(['user_id' => $teacher->id, 'subject_id' => $offering->subject_id]);
        }

        $problem = app(TimetableProblemBuilder::class)->build($period, TeacherSelectionMode::EligibleTeachers);

        $this->assertEqualsCanonicalizing(
            ["u{$first->id}", "u{$second->id}"],
            $problem->payload['requirements'][0]['teacher_ids'],
        );
        $this->assertNotContains("u{$outsider->id}", $problem->payload['requirements'][0]['teacher_ids']);
    }

    public function test_unavailability_reaches_the_solver_by_day_and_block(): void
    {
        [$period, , , $teacher] = $this->scenario();
        $block = $this->lessonBlock('08:00', '08:45');
        TeacherUnavailability::factory()->create(['user_id' => $teacher->id, 'weekday_id' => 1, 'timetable_block_id' => $block->id]);
        TeacherUnavailability::factory()->create(['user_id' => $teacher->id, 'weekday_id' => 2, 'timetable_block_id' => null]);

        $problem = app(TimetableProblemBuilder::class)->build($period, TeacherSelectionMode::FixedAssignments);

        $this->assertSame(["b{$block->id}"], $problem->payload['teachers'][0]['unavailable']->{'1'});
        $this->assertSame(['*'], $problem->payload['teachers'][0]['unavailable']->{'2'});
    }

    public function test_a_solved_schedule_becomes_a_draft_timetable_and_an_audit_event(): void
    {
        [$period, $section, $offering, $teacher] = $this->scenario();
        $block = $this->lessonBlock('08:00', '08:45');
        $this->fakeSolver([
            'status' => 'optimal',
            'lessons' => [[
                'requirement_id' => "r{$offering->id}-{$section->id}",
                'group_id' => "g{$section->id}",
                'subject_id' => "s{$offering->subject_id}",
                'teacher_id' => "u{$teacher->id}",
                'day' => 1,
                'block_id' => "b{$block->id}",
            ]],
            'metrics' => ['objective' => 0],
            'diagnostics' => [],
        ]);

        $run = app(GenerateTimetables::class)->generate($period, TeacherSelectionMode::FixedAssignments, 10, $this->admin());

        $this->assertSame(TimetableGenerationStatus::Succeeded, $run->status);
        $this->assertSame('optimal', $run->solver_status);

        $timetable = Timetable::query()->findOrFail($run->timetable_ids[0]);
        $this->assertSame(TimetableStatus::Draft, $timetable->status);
        $this->assertSame($section->id, $timetable->academic_cycle_section_id);

        $slot = $timetable->timeSlots()->firstOrFail();
        $this->assertSame('08:00', substr((string) $slot->getRawOriginal('start_time'), 0, 5));
        $this->assertSame(1, $slot->weekdays()->count());

        $this->assertTrue(AuditEvent::query()->where('action', AuditAction::TimetableGenerated)->where('subject_id', $run->id)->exists());
        Http::assertSent(fn (Request $request): bool => $request->url() === rtrim(config('timetable.solver.url'), '/').'/solve');
    }

    public function test_a_second_run_starts_the_next_revision_of_the_section(): void
    {
        [$period, $section, $offering, $teacher] = $this->scenario();
        $block = $this->lessonBlock('08:00', '08:45');
        $this->fakeSolver($this->oneLesson($section, $offering, $teacher, $block));

        $generate = app(GenerateTimetables::class);
        $first = $generate->generate($period, TeacherSelectionMode::FixedAssignments, 10, $this->admin());
        $second = $generate->generate($period, TeacherSelectionMode::FixedAssignments, 10, $this->admin());

        $this->assertSame(1, Timetable::query()->findOrFail($first->timetable_ids[0])->revision);
        $this->assertSame(2, Timetable::query()->findOrFail($second->timetable_ids[0])->revision);
    }

    public function test_choosing_teachers_assigns_the_one_the_solver_picked(): void
    {
        [$period, $section, $offering] = $this->scenario(assign: false);
        $block = $this->lessonBlock('08:00', '08:45');
        $teacher = $this->teacher();
        TeacherEligibility::factory()->create(['user_id' => $teacher->id, 'subject_id' => $offering->subject_id]);
        $this->fakeSolver($this->oneLesson($section, $offering, $teacher, $block));

        app(GenerateTimetables::class)->generate($period, TeacherSelectionMode::EligibleTeachers, 10, $this->admin());

        $this->assertTrue(TeachingAssignment::query()
            ->where('course_offering_id', $offering->id)
            ->where('user_id', $teacher->id)
            ->runningOn()
            ->exists());
    }

    public function test_choosing_among_cleared_teachers_replaces_the_lead_teacher_the_offering_had(): void
    {
        [$period, $section, $offering, $previous] = $this->scenario();
        $block = $this->lessonBlock('08:00', '08:45');
        $replacement = $this->teacher();
        TeacherEligibility::factory()->create(['user_id' => $replacement->id, 'subject_id' => $offering->subject_id]);
        $this->fakeSolver($this->oneLesson($section, $offering, $replacement, $block));

        $run = app(GenerateTimetables::class)->generate($period, TeacherSelectionMode::EligibleTeachers, 10, $this->admin());

        $this->assertFalse(TeachingAssignment::query()->where('course_offering_id', $offering->id)->forTeacher($previous)->runningOn()->exists());
        $this->assertTrue(TeachingAssignment::query()->where('course_offering_id', $offering->id)->forTeacher($replacement)->runningOn()->exists());
        $this->assertTrue(AuditEvent::query()->where('action', AuditAction::TeachingAssignmentEnded)->exists());
        $this->assertStringContainsString('replaced in 1 offerings', implode(' ', $run->diagnostics));
    }

    public function test_keeping_assigned_teachers_never_ends_an_assignment(): void
    {
        [$period, $section, $offering, $first] = $this->scenario();
        $second = $this->teacher();
        app(AssignTeacher::class)->assign($offering, $second);
        $block = $this->lessonBlock('08:00', '08:45');
        $this->fakeSolver($this->oneLesson($section, $offering, $second, $block));

        app(GenerateTimetables::class)->generate($period, TeacherSelectionMode::AssignedThenEligible, 10, $this->admin());

        $this->assertTrue(TeachingAssignment::query()->where('course_offering_id', $offering->id)->forTeacher($first)->runningOn()->exists());
        $this->assertTrue(TeachingAssignment::query()->where('course_offering_id', $offering->id)->forTeacher($second)->runningOn()->exists());
    }

    public function test_an_infeasible_answer_creates_no_timetable_and_keeps_the_run(): void
    {
        [$period] = $this->scenario();
        $this->lessonBlock('08:00', '08:45');
        $this->fakeSolver(['status' => 'infeasible', 'lessons' => [], 'metrics' => [], 'diagnostics' => ['Not enough periods.']]);

        $before = Timetable::query()->count();

        $run = app(GenerateTimetables::class)->generate($period, TeacherSelectionMode::FixedAssignments, 10, $this->admin());

        $this->assertSame(TimetableGenerationStatus::Infeasible, $run->status);
        $this->assertContains('Not enough periods.', $run->diagnostics);
        $this->assertSame([], $run->timetable_ids);
        $this->assertSame($before, Timetable::query()->count());
    }

    public function test_an_unreachable_solver_keeps_a_failed_run_and_says_so(): void
    {
        [$period] = $this->scenario();
        $this->lessonBlock('08:00', '08:45');
        Http::fake(fn () => throw new ConnectionException('refused'));

        try {
            app(GenerateTimetables::class)->generate($period, TeacherSelectionMode::FixedAssignments, 10, $this->admin());
            $this->fail('The solver failure should have been thrown.');
        } catch (TimetableSolverException) {
            $this->assertSame(TimetableGenerationStatus::Failed, TimetableGenerationRun::query()->firstOrFail()->status);
        }
    }

    public function test_a_rejected_request_names_the_reason(): void
    {
        [$period] = $this->scenario();
        $this->lessonBlock('08:00', '08:45');
        Http::fake(['*' => Http::response(['detail' => [['msg' => 'Value error, los bloques se solapan']]], 422)]);

        $this->expectException(TimetableSolverException::class);
        $this->expectExceptionMessage('los bloques se solapan');

        app(GenerateTimetables::class)->generate($period, TeacherSelectionMode::FixedAssignments, 10, $this->admin());
    }

    /**
     * Create a period with one active section, one active offering and its lead teacher.
     *
     * @return array{0: AcademicPeriod, 1: AcademicCycleSection, 2: CourseOffering, 3: User}
     */
    private function scenario(bool $assign = true): array
    {
        $this->authorized_user([]);
        $school = $this->workingSchool();
        $period = AcademicPeriod::query()->findOrFail(current_academic_period_id());

        $section = AcademicCycleSection::factory()->create([
            'school_id' => $school->id,
            'academic_year_id' => $period->academic_year_id,
            'status' => AcademicStructureStatus::Active,
        ]);

        $offering = CourseOffering::factory()->create([
            'school_id' => $school->id,
            'academic_year_id' => $period->academic_year_id,
            'academic_period_id' => $period->id,
            'academic_level_id' => $section->academic_level_id,
            'subject_id' => Subject::factory()->create(['school_id' => $school->id])->id,
            'status' => CourseOfferingStatus::Active,
            'planned_periods_per_week' => 1,
        ]);
        $offering->cycleSections()->attach($section);

        $teacher = $this->teacher();

        if ($assign) {
            app(AssignTeacher::class)->assign($offering, $teacher);
        }

        return [$period, $section, $offering, $teacher];
    }

    private function teacher(): User
    {
        $teacher = $this->memberOf($this->workingSchool());
        $teacher->assignRole(Role::Teacher->value);

        return $teacher->fresh();
    }

    private function admin(): User
    {
        return auth()->user();
    }

    private function lessonBlock(string $start, string $stop): TimetableBlock
    {
        return TimetableBlock::factory()->create([
            'school_id' => $this->workingSchool()->id,
            'academic_level_id' => null,
            'kind' => TimetableBlockKind::Lesson,
            'start_time' => $start,
            'stop_time' => $stop,
        ]);
    }

    private function recessBlock(string $start, string $stop): TimetableBlock
    {
        return TimetableBlock::factory()->create([
            'school_id' => $this->workingSchool()->id,
            'academic_level_id' => null,
            'kind' => TimetableBlockKind::Recess,
            'start_time' => $start,
            'stop_time' => $stop,
        ]);
    }

    /**
     * @param  array<string, mixed>  $body
     */
    private function fakeSolver(array $body): void
    {
        Http::fake(['*' => Http::response($body)]);
    }

    /**
     * @return array<string, mixed>
     */
    private function oneLesson(AcademicCycleSection $section, CourseOffering $offering, User $teacher, TimetableBlock $block): array
    {
        return [
            'status' => 'optimal',
            'lessons' => [[
                'requirement_id' => "r{$offering->id}-{$section->id}",
                'group_id' => "g{$section->id}",
                'subject_id' => "s{$offering->subject_id}",
                'teacher_id' => "u{$teacher->id}",
                'day' => 1,
                'block_id' => "b{$block->id}",
            ]],
            'metrics' => [],
            'diagnostics' => [],
        ];
    }
}
