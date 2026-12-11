<?php

namespace Tests\Feature;

use App\Actions\Report\RequestReport;
use App\Enums\AcademicStructureStatus;
use App\Enums\InstructionalModel;
use App\Enums\RosterMode;
use App\Enums\TimetableStatus;
use App\Livewire\ReportDesk;
use App\Models\AcademicCycleSection;
use App\Models\AcademicPeriod;
use App\Models\CourseOffering;
use App\Models\InstructionalModelSetting;
use App\Models\ReportRun;
use App\Models\Subject;
use App\Models\TeachingAssignment;
use App\Models\Timetable;
use App\Models\TimetableRecord;
use App\Models\TimetableTimeSlot;
use App\Models\User;
use App\Models\Weekday;
use App\Reports\TeacherScheduleReport;
use App\Traits\FeatureTestTrait;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * The teacher schedule report lists every lesson each teacher teaches.
 */
class TeacherScheduleReportTest extends TestCase
{
    use FeatureTestTrait;
    use RefreshDatabase;

    private AcademicPeriod $period;

    private AcademicCycleSection $section;

    protected function setUp(): void
    {
        parent::setUp();

        $this->period = AcademicPeriod::query()->findOrFail(current_academic_period_id());
        $this->period->update(['starts_on' => now()->subMonth()->toDateString(), 'ends_on' => now()->addMonths(3)->toDateString()]);
        InstructionalModelSetting::query()->updateOrCreate(
            ['school_id' => $this->workingSchool()->id, 'academic_year_id' => $this->period->academic_year_id],
            ['model' => InstructionalModel::SubjectBasedSchedule],
        );
        $this->section = AcademicCycleSection::factory()->create([
            'school_id' => $this->workingSchool()->id,
            'academic_year_id' => $this->period->academic_year_id,
            'status' => AcademicStructureStatus::Active,
        ]);
    }

    public function test_each_teacher_gets_their_own_lessons_sorted_by_name(): void
    {
        $algebra = $this->offering('Mathematics', 'Algebra B');
        $history = $this->offering('History', null);
        $this->teacherOf($history, 'Ms Zane');
        $this->teacherOf($algebra, 'Ms Okafor');
        $this->subjectTimetable($algebra, 'Algebra B times', '09:00', '10:00');
        $this->subjectTimetable($history, 'History times', '11:00', '12:00');

        $rows = app(TeacherScheduleReport::class)->rows(['school_id' => $this->workingSchool()->id]);

        $this->assertSame(['Ms Okafor', 'Ms Zane'], $rows->pluck(0)->all());
        $this->assertSame(['09:00 – 10:00', 'Algebra B · Mathematics (Algebra B times)'], array_slice($rows[0], 1, 2));
        $this->assertSame('11:00 – 12:00', $rows[1][1]);
    }

    public function test_a_teacher_without_a_published_timetable_still_appears(): void
    {
        $offering = $this->offering('Art', null);
        $this->teacherOf($offering, 'Ms Lone');
        $this->subjectTimetable($offering, 'Art times', publish: false);

        $rows = app(TeacherScheduleReport::class)->rows(['school_id' => $this->workingSchool()->id]);

        $this->assertCount(1, $rows);
        $this->assertSame('Ms Lone', $rows[0][0]);
        $this->assertSame('No lesson in a published timetable', $rows[0][1]);
    }

    public function test_the_report_can_be_narrowed_to_one_teacher(): void
    {
        $algebra = $this->offering('Mathematics', 'Algebra B');
        $history = $this->offering('History', null);
        $okafor = $this->teacherOf($algebra, 'Ms Okafor');
        $this->teacherOf($history, 'Ms Zane');
        $this->subjectTimetable($algebra, 'Algebra B times');
        $this->subjectTimetable($history, 'History times', '11:00', '12:00');

        $rows = app(TeacherScheduleReport::class)->rows(['school_id' => $this->workingSchool()->id, 'user_id' => $okafor->id]);

        $this->assertSame(['Ms Okafor'], $rows->pluck(0)->unique()->values()->all());
    }

    public function test_the_report_is_built_into_a_file_for_someone_who_may_read_timetables(): void
    {
        Storage::fake('local');
        $this->authorized_user(['create report', 'read report', 'read timetable']);
        $algebra = $this->offering('Mathematics', 'Algebra B');
        $this->teacherOf($algebra, 'Ms Okafor');
        $this->subjectTimetable($algebra, 'Algebra B times', '09:00', '10:00');

        $run = app(RequestReport::class)->request('teacher-schedule')->fresh();
        $csv = Storage::disk('local')->get($run->file_path);

        $this->assertStringContainsString('Teacher', $csv);
        $this->assertStringContainsString('Ms Okafor', $csv);
        $this->assertStringContainsString('Algebra B', $csv);
    }

    public function test_each_lesson_sits_under_its_day_in_the_grid(): void
    {
        $offering = $this->offering('Mathematics', 'Algebra B');
        $this->teacherOf($offering, 'Ms Okafor');
        $this->subjectTimetable($offering, 'Algebra B times', '09:00', '10:00');
        $monday = app(TeacherScheduleReport::class)->columns()[2];

        $rows = app(TeacherScheduleReport::class)->rows(['school_id' => $this->workingSchool()->id]);

        $this->assertSame('Monday', $monday);
        $this->assertSame('Algebra B · Mathematics (Algebra B times)', $rows[0][2]);
        $this->assertNull($rows[0][3]);
        $this->assertCount(count(app(TeacherScheduleReport::class)->columns()), $rows[0]);
    }

    public function test_the_headings_follow_the_language(): void
    {
        app()->setLocale('es');

        $this->assertSame(['Docente', 'Hora', 'Lunes', 'Martes', 'Miércoles', 'Jueves', 'Viernes', 'Otros días'], app(TeacherScheduleReport::class)->columns());
    }

    public function test_the_sheets_print_one_section_for_each_teacher(): void
    {
        $user = $this->authorized_user(['read timetable']);
        $this->twoTeachersWithLessons();

        $user->get(route('timetable-teacher-sheets.show'))
            ->assertOk()
            ->assertSee('Ms Okafor')
            ->assertSee('Ms Zane')
            ->assertSee('Algebra B · Mathematics')
            ->assertSee('09:00 – 10:00');
    }

    public function test_the_sheets_can_be_narrowed_to_one_teacher(): void
    {
        $user = $this->authorized_user(['read timetable']);
        [$okafor] = $this->twoTeachersWithLessons();

        $user->get(route('timetable-teacher-sheets.show', ['teacher' => $okafor->id]))
            ->assertOk()
            ->assertSee('Ms Okafor')
            ->assertDontSee('Ms Zane');
    }

    public function test_a_person_who_is_not_a_teacher_has_no_sheet(): void
    {
        $user = $this->authorized_user(['read timetable']);
        $this->twoTeachersWithLessons();

        $user->get(route('timetable-teacher-sheets.show', ['teacher' => 999999]))->assertNotFound();
    }

    public function test_the_sheets_need_permission_to_read_timetables(): void
    {
        $user = $this->authorized_user(['read student']);

        $user->get(route('timetable-teacher-sheets.show'))->assertForbidden();
    }

    public function test_the_report_desk_asks_for_one_teacher_when_one_is_chosen(): void
    {
        $this->authorized_user(['create report', 'read report', 'read timetable']);
        [$okafor] = $this->twoTeachersWithLessons();

        Livewire::test(ReportDesk::class)
            ->set('type', 'teacher-schedule')
            ->set('teacherId', (string) $okafor->id)
            ->call('build')
            ->assertHasNoErrors();

        $this->assertSame(['user_id' => $okafor->id], ReportRun::query()->firstOrFail()->parameters);
    }

    public function test_the_report_desk_asks_for_every_teacher_when_none_is_chosen(): void
    {
        $this->authorized_user(['create report', 'read report', 'read timetable']);
        $this->twoTeachersWithLessons();

        Livewire::test(ReportDesk::class)
            ->set('type', 'teacher-schedule')
            ->call('build')
            ->assertHasNoErrors();

        $this->assertNull(ReportRun::query()->firstOrFail()->parameters);
    }

    public function test_the_report_desk_refuses_a_teacher_of_another_school(): void
    {
        $this->authorized_user(['create report', 'read report', 'read timetable']);
        $this->twoTeachersWithLessons();

        Livewire::test(ReportDesk::class)
            ->set('type', 'teacher-schedule')
            ->set('teacherId', '999999')
            ->call('build')
            ->assertHasErrors('teacherId');

        $this->assertSame(0, ReportRun::count());
    }

    /**
     * @return array{User, User}
     */
    private function twoTeachersWithLessons(): array
    {
        $algebra = $this->offering('Mathematics', 'Algebra B');
        $history = $this->offering('History', null);
        $okafor = $this->teacherOf($algebra, 'Ms Okafor');
        $zane = $this->teacherOf($history, 'Ms Zane');
        $this->subjectTimetable($algebra, 'Algebra B times', '09:00', '10:00');
        $this->subjectTimetable($history, 'History times', '11:00', '12:00');

        return [$okafor, $zane];
    }

    private function offering(string $subjectName, ?string $name): CourseOffering
    {
        return CourseOffering::factory()->create([
            'school_id' => $this->workingSchool()->id,
            'academic_year_id' => $this->period->academic_year_id,
            'academic_period_id' => $this->period->id,
            'academic_level_id' => $this->section->academic_level_id,
            'subject_id' => Subject::factory()->create(['school_id' => $this->workingSchool()->id, 'name' => $subjectName])->id,
            'name' => $name,
            'roster_mode' => RosterMode::IndividualRoster,
        ]);
    }

    private function teacherOf(CourseOffering $offering, string $name): User
    {
        $teacher = $this->memberOf($this->workingSchool(), User::factory()->create(['name' => $name]));

        TeachingAssignment::create([
            'school_id' => $offering->school_id,
            'subject_id' => $offering->subject_id,
            'user_id' => $teacher->id,
            'academic_year_id' => $offering->academic_year_id,
            'academic_period_id' => $offering->academic_period_id,
            'course_offering_id' => $offering->id,
            'starts_on' => now()->subDay()->toDateString(),
        ]);

        return $teacher;
    }

    private function subjectTimetable(CourseOffering $offering, string $name, string $start = '08:00', string $stop = '09:00', bool $publish = true): Timetable
    {
        $timetable = Timetable::factory()->create([
            'name' => $name,
            'academic_period_id' => $offering->academic_period_id,
            'academic_cycle_section_id' => null,
            'course_offering_id' => $offering->id,
        ]);
        $slot = TimetableTimeSlot::create(['timetable_id' => $timetable->id, 'start_time' => $start, 'stop_time' => $stop]);
        TimetableRecord::create([
            'timetable_time_slot_id' => $slot->id,
            'weekday_id' => Weekday::firstOrFail()->id,
            'timetable_time_slot_weekdayable_id' => $offering->subject_id,
            'timetable_time_slot_weekdayable_type' => $offering->subject->getMorphClass(),
        ]);

        if ($publish) {
            Timetable::query()->whereKey($timetable->id)->update(['status' => TimetableStatus::Published->value, 'published_at' => now()]);
        }

        return $timetable->fresh();
    }
}
