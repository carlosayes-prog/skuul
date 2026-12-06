<?php

namespace Tests\Feature;

use App\Enums\Role;
use App\Enums\TimetableBlockKind;
use App\Livewire\TeacherTimetableRules;
use App\Livewire\TimetableBlocksManager;
use App\Livewire\TimetableGeneratorForm;
use App\Livewire\TimetableOfferingRules;
use App\Models\Installation;
use App\Models\CourseOffering;
use App\Models\TeacherUnavailability;
use App\Models\TimetableBlock;
use App\Models\TimetableGenerationRun;
use App\Models\User;
use App\Traits\FeatureTestTrait;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Tests\TestCase;

/**
 * The screens of the timetable generator answer to two permissions.
 */
class TimetableGeneratorScreenTest extends TestCase
{
    use FeatureTestTrait;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Installation::withoutGlobalScopes()->update(['locale' => 'en']);
    }

    public function test_the_pages_refuse_someone_without_the_permissions(): void
    {
        $user = $this->authorized_user(['read timetable']);

        foreach (['timetable-generator.index', 'timetable-blocks.index', 'timetable-teacher-rules.index', 'timetable-offering-rules.index'] as $name) {
            $user->get(route($name))->assertForbidden();
        }
    }

    public function test_the_pages_open_for_someone_with_the_permissions(): void
    {
        $user = $this->authorized_user(['read timetable', 'generate timetable', 'manage timetable rules']);

        $user->get(route('timetable-generator.index'))->assertOk()->assertSee('Generate drafts');
        $user->get(route('timetable-blocks.index'))->assertOk()->assertSee('Add the block');
        $user->get(route('timetable-teacher-rules.index'))->assertOk()->assertSee('Choose a teacher');
        $user->get(route('timetable-offering-rules.index'))->assertOk();
    }

    public function test_the_menu_lists_the_generator_pages_only_for_those_who_may_use_them(): void
    {
        $user = $this->authorized_user(['read timetable', 'generate timetable', 'manage timetable rules']);

        $user->get(route('dashboard'))
            ->assertSee('Generate timetables')
            ->assertSee('School day')
            ->assertSee('Teacher rules')
            ->assertSee('Offering rules');

        $reader = $this->authorized_user(['read timetable']);

        $reader->get(route('dashboard'))
            ->assertDontSee('Generate timetables')
            ->assertDontSee('Teacher rules');
    }

    public function test_a_component_refuses_a_direct_call_without_the_permission(): void
    {
        $this->authorized_user(['read timetable']);

        Livewire::test(TimetableBlocksManager::class)->assertForbidden();
        Livewire::test(TimetableGeneratorForm::class)->assertForbidden();
        Livewire::test(TeacherTimetableRules::class)->assertForbidden();
        Livewire::test(TimetableOfferingRules::class)->assertForbidden();
    }

    public function test_a_block_is_added_and_an_overlapping_one_is_refused(): void
    {
        $this->authorized_user(['manage timetable rules']);

        Livewire::test(TimetableBlocksManager::class)
            ->set('name', 'Period 1')
            ->set('kind', 'lesson')
            ->set('startTime', '08:00')
            ->set('stopTime', '08:45')
            ->call('add')
            ->assertHasNoErrors()
            ->set('name', 'Period 2')
            ->set('startTime', '08:30')
            ->set('stopTime', '09:15')
            ->call('add')
            ->assertHasErrors('startTime');

        $this->assertSame(1, TimetableBlock::query()->count());
    }

    public function test_a_block_must_end_after_it_starts(): void
    {
        $this->authorized_user(['manage timetable rules']);

        Livewire::test(TimetableBlocksManager::class)
            ->set('name', 'Backwards')
            ->set('startTime', '09:00')
            ->set('stopTime', '08:00')
            ->call('add')
            ->assertHasErrors('stopTime');
    }

    public function test_a_block_is_removed(): void
    {
        $this->authorized_user(['manage timetable rules']);
        $block = TimetableBlock::factory()->create(['school_id' => $this->workingSchool()->id, 'kind' => TimetableBlockKind::Lesson]);

        Livewire::test(TimetableBlocksManager::class)->call('remove', $block->id);

        $this->assertModelMissing($block);
    }

    public function test_a_teachers_day_off_is_saved_once(): void
    {
        $this->authorized_user(['manage timetable rules']);
        $teacher = $this->teacher();

        Livewire::test(TeacherTimetableRules::class)
            ->set('teacherId', $teacher->id)
            ->set('weekdayId', 2)
            ->call('addUnavailability')
            ->call('addUnavailability');

        $this->assertSame(1, TeacherUnavailability::query()->where('user_id', $teacher->id)->count());
    }

    public function test_a_person_who_is_not_a_teacher_of_the_school_gets_no_rules(): void
    {
        $this->authorized_user(['manage timetable rules']);
        $outsider = User::factory()->create();

        try {
            Livewire::test(TeacherTimetableRules::class)
                ->set('teacherId', $outsider->id)
                ->call('addUnavailability');
        } catch (HttpException) {
            // The refusal is the point; the count below proves nothing was saved.
        }

        $this->assertSame(0, TeacherUnavailability::query()->count());
    }

    public function test_workload_limits_are_saved_and_cleared_with_empty_fields(): void
    {
        $this->authorized_user(['manage timetable rules']);
        $teacher = $this->teacher();

        Livewire::test(TeacherTimetableRules::class)
            ->set('teacherId', $teacher->id)
            ->set('maxPerDay', 5)
            ->set('maxPerWeek', 22)
            ->call('saveLimits')
            ->assertHasNoErrors();

        $this->assertDatabaseHas('teacher_workload_limits', ['user_id' => $teacher->id, 'max_periods_per_day' => 5, 'max_periods_per_week' => 22]);

        Livewire::test(TeacherTimetableRules::class)
            ->set('teacherId', $teacher->id)
            ->set('maxPerDay', null)
            ->set('maxPerWeek', null)
            ->call('saveLimits');

        $this->assertDatabaseHas('teacher_workload_limits', ['user_id' => $teacher->id, 'max_periods_per_day' => null, 'max_periods_per_week' => null]);
    }

    public function test_offering_rules_are_saved(): void
    {
        $this->authorized_user(['manage timetable rules']);
        $offering = CourseOffering::factory()->create([
            'school_id' => $this->workingSchool()->id,
            'academic_period_id' => current_academic_period_id(),
        ]);

        Livewire::test(TimetableOfferingRules::class)
            ->set("rules.{$offering->id}.weekly", 4)
            ->set("rules.{$offering->id}.daily", 1)
            ->set("rules.{$offering->id}.doubles", 1)
            ->call('save', $offering->id)
            ->assertHasNoErrors();

        $offering->refresh();
        $this->assertSame(4, $offering->planned_periods_per_week);
        $this->assertSame(1, $offering->max_periods_per_day);
        $this->assertSame(1, $offering->double_periods);
    }

    public function test_generating_with_no_school_day_keeps_a_failed_run_that_says_why(): void
    {
        $this->authorized_user(['generate timetable']);

        Livewire::test(TimetableGeneratorForm::class)->call('generate')->assertHasNoErrors();

        $run = TimetableGenerationRun::query()->firstOrFail();
        $this->assertSame('failed', $run->status->value);
        $this->assertStringContainsString('school day', implode(' ', $run->diagnostics));
    }

    public function test_the_time_limit_is_bounded(): void
    {
        $this->authorized_user(['generate timetable']);

        Livewire::test(TimetableGeneratorForm::class)
            ->set('timeLimit', 100000)
            ->call('generate')
            ->assertHasErrors('timeLimit');
    }

    private function teacher(): User
    {
        $teacher = $this->memberOf($this->workingSchool());
        $teacher->assignRole(Role::Teacher->value);

        return $teacher->fresh();
    }
}
