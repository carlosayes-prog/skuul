<?php

namespace Database\Seeders;

use App\Enums\TeachingRole;
use App\Enums\TimetableBlockKind;
use App\Models\CourseOffering;
use App\Models\School;
use App\Models\Subject;
use App\Models\TeacherEligibility;
use App\Models\TeacherUnavailability;
use App\Models\TeacherWorkloadLimit;
use App\Models\TeachingAssignment;
use App\Models\TimetableBlock;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

/**
 * Add the timetable generator's rules to the demo school.
 *
 * Run it after DemoSchoolSeeder, in a disposable installation only. It sets up
 * a school day of eight periods with a break and lunch, clears each teacher for
 * their own subject and the next one, limits their load, and gives one teacher
 * a short day off. The demo offerings already have their lead teachers, so
 * all three teacher modes work. Running it twice changes nothing.
 */
class TimetableDemoSeeder extends Seeder
{
    public const CAMPUS = 'Riverside High School';

    /**
     * @var list<array{name: string, kind: TimetableBlockKind, start: string, stop: string}>
     */
    private const SCHOOL_DAY = [
        ['name' => 'Period 1', 'kind' => TimetableBlockKind::Lesson, 'start' => '08:00', 'stop' => '08:45'],
        ['name' => 'Period 2', 'kind' => TimetableBlockKind::Lesson, 'start' => '08:45', 'stop' => '09:30'],
        ['name' => 'Break', 'kind' => TimetableBlockKind::Recess, 'start' => '09:30', 'stop' => '09:45'],
        ['name' => 'Period 3', 'kind' => TimetableBlockKind::Lesson, 'start' => '09:45', 'stop' => '10:30'],
        ['name' => 'Period 4', 'kind' => TimetableBlockKind::Lesson, 'start' => '10:30', 'stop' => '11:15'],
        ['name' => 'Period 5', 'kind' => TimetableBlockKind::Lesson, 'start' => '11:15', 'stop' => '12:00'],
        ['name' => 'Lunch', 'kind' => TimetableBlockKind::Recess, 'start' => '12:00', 'stop' => '12:30'],
        ['name' => 'Period 6', 'kind' => TimetableBlockKind::Lesson, 'start' => '12:30', 'stop' => '13:15'],
        ['name' => 'Period 7', 'kind' => TimetableBlockKind::Lesson, 'start' => '13:15', 'stop' => '14:00'],
        ['name' => 'Period 8', 'kind' => TimetableBlockKind::Lesson, 'start' => '14:00', 'stop' => '14:45'],
    ];

    private const MAX_PERIODS_PER_DAY = 7;

    private const MAX_PERIODS_PER_WEEK = 34;

    private const WEDNESDAY = 3;

    public function run(): void
    {
        $school = School::query()->where('name', self::CAMPUS)->first();

        if ($school === null) {
            $this->command?->error('Run DemoSchoolSeeder first: the demo school does not exist.');

            return;
        }

        school_context()->set($school, remember: false);

        DB::transaction(function () use ($school): void {
            $this->createSchoolDay($school);

            $teacherBySubject = $this->leadTeacherBySubject($school);

            $this->clearTeachersForSubjects($school, $teacherBySubject);
            $this->limitWorkloads($school, $teacherBySubject);
            $this->giveAShortDayOff($school, $teacherBySubject);
        });
    }

    private function createSchoolDay(School $school): void
    {
        foreach (self::SCHOOL_DAY as $position => $block) {
            TimetableBlock::query()->updateOrCreate(
                ['school_id' => $school->id, 'academic_level_id' => null, 'name' => $block['name']],
                ['kind' => $block['kind'], 'start_time' => $block['start'], 'stop_time' => $block['stop'], 'position' => $position],
            );
        }
    }

    /**
     * Get the one teacher who leads each subject's offerings.
     *
     * @return array<int, int> subject id => teacher id
     */
    private function leadTeacherBySubject(School $school): array
    {
        $subjects = CourseOffering::query()->inSchool($school->id)->pluck('subject_id', 'id');

        return TeachingAssignment::query()
            ->inSchool($school->id)
            ->where('role', TeachingRole::Lead)
            ->whereIn('course_offering_id', $subjects->keys())
            ->orderBy('id')
            ->get(['course_offering_id', 'user_id'])
            ->mapWithKeys(fn (TeachingAssignment $assignment): array => [(int) $subjects[$assignment->course_offering_id] => (int) $assignment->user_id])
            ->sortKeys()
            ->all();
    }

    /**
     * Clear each teacher for their own subject and the next, so the choice of teachers has real options.
     *
     * @param  array<int, int>  $teacherBySubject
     */
    private function clearTeachersForSubjects(School $school, array $teacherBySubject): void
    {
        $subjectIds = array_keys($teacherBySubject);

        foreach ($subjectIds as $index => $subjectId) {
            $nextSubjectId = $subjectIds[($index + 1) % count($subjectIds)];

            foreach ([$subjectId, $nextSubjectId] as $clearedSubjectId) {
                TeacherEligibility::query()->firstOrCreate([
                    'school_id' => $school->id,
                    'user_id' => $teacherBySubject[$subjectId],
                    'subject_id' => $clearedSubjectId,
                    'academic_level_id' => null,
                ]);
            }
        }
    }

    /**
     * @param  array<int, int>  $teacherBySubject
     */
    private function limitWorkloads(School $school, array $teacherBySubject): void
    {
        foreach (array_unique($teacherBySubject) as $teacherId) {
            TeacherWorkloadLimit::query()->updateOrCreate(
                ['school_id' => $school->id, 'user_id' => $teacherId],
                ['max_periods_per_day' => self::MAX_PERIODS_PER_DAY, 'max_periods_per_week' => self::MAX_PERIODS_PER_WEEK],
            );
        }
    }

    /**
     * The Visual Arts teacher cannot teach the last two periods on Wednesday.
     *
     * @param  array<int, int>  $teacherBySubject
     */
    private function giveAShortDayOff(School $school, array $teacherBySubject): void
    {
        $subjectId = Subject::query()->inSchool($school->id)->where('name', 'Visual Arts')->value('id');
        $teacherId = $teacherBySubject[$subjectId] ?? null;

        if ($teacherId === null) {
            return;
        }

        $blocks = TimetableBlock::query()->inSchool($school->id)->whereIn('name', ['Period 7', 'Period 8'])->pluck('id');

        foreach ($blocks as $blockId) {
            TeacherUnavailability::query()->firstOrCreate([
                'school_id' => $school->id,
                'user_id' => $teacherId,
                'weekday_id' => self::WEDNESDAY,
                'timetable_block_id' => $blockId,
            ]);
        }
    }
}
