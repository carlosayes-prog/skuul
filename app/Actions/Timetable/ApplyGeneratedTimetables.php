<?php

namespace App\Actions\Timetable;

use App\Actions\Curriculum\AssignTeacher;
use App\Enums\TeacherSelectionMode;
use App\Enums\TeachingRole;
use App\Enums\TimetableStatus;
use App\Models\AcademicCycleSection;
use App\Models\AcademicPeriod;
use App\Models\CourseOffering;
use App\Models\TeachingAssignment;
use App\Models\Timetable;
use App\Models\TimetableBlock;
use App\Models\User;
use App\Services\Timetable\Generation\GenerationProblem;
use App\Services\Timetable\TimeSlotService;
use Illuminate\Support\Facades\DB;

/**
 * Write the solver's schedule as draft timetables, one per home section.
 *
 * Nothing is published. A section that already has a timetable gets a new
 * revision, so the school reviews the draft before it replaces anything.
 */
class ApplyGeneratedTimetables
{
    public function __construct(
        private TimeSlotService $timeSlots,
        private AssignTeacher $assignTeacher,
    ) {}

    /**
     * Create the drafts and assign the teachers the solver chose.
     *
     * @param  array<int, array{requirement_id: string, group_id: string, subject_id: string, teacher_id: string, day: int, block_id: string}>  $lessons
     * @return array{timetables: array<int, Timetable>, assignments: int, warnings: array<int, string>}
     */
    public function apply(
        AcademicPeriod $period,
        GenerationProblem $problem,
        array $lessons,
        TeacherSelectionMode $mode,
        ?User $actor = null,
    ): array {
        return DB::transaction(function () use ($period, $problem, $lessons, $mode, $actor): array {
            $warnings = [];
            $assignments = $mode->choosesTeachers()
                ? $this->assignChosenTeachers($problem, $lessons, $mode, $actor, $warnings)
                : 0;

            return [
                'timetables' => $this->createDrafts($period, $problem, $lessons),
                'assignments' => $assignments,
                'warnings' => $warnings,
            ];
        });
    }

    /**
     * Give each offering the teacher the solver picked.
     *
     * When the mode ignores the assigned teachers, the lead teachers the
     * offering had are ended yesterday, so the chosen one leads from today.
     * The other modes never end an assignment.
     *
     * @param  array<int, array<string, mixed>>  $lessons
     * @param  array<int, string>  $warnings  gets a line when lead teachers were replaced
     */
    private function assignChosenTeachers(GenerationProblem $problem, array $lessons, TeacherSelectionMode $mode, ?User $actor, array &$warnings): int
    {
        $chosen = [];

        foreach ($lessons as $lesson) {
            $offeringId = $problem->requirements[$lesson['requirement_id']]['offering_id'] ?? null;

            if ($offeringId !== null) {
                $chosen[$offeringId] ??= (int) ltrim((string) $lesson['teacher_id'], 'u');
            }
        }

        $created = 0;
        $replaced = 0;
        $yesterday = school_today()->subDay();

        foreach ($chosen as $offeringId => $teacherId) {
            $offering = CourseOffering::query()->with('subject')->findOrFail($offeringId);
            $teacher = User::query()->findOrFail($teacherId);

            $alreadyRunning = TeachingAssignment::query()
                ->where('course_offering_id', $offering->id)
                ->where('academic_cycle_section_id', null)
                ->forTeacher($teacher)
                ->runningOn()
                ->exists();

            $this->assignTeacher->assign($offering, $teacher, TeachingRole::Lead, null, $actor);

            if (!$alreadyRunning) {
                $created++;
            }

            if ($mode !== TeacherSelectionMode::EligibleTeachers) {
                continue;
            }

            $others = TeachingAssignment::query()
                ->where('course_offering_id', $offering->id)
                ->where('role', TeachingRole::Lead)
                ->where('user_id', '!=', $teacher->id)
                ->runningOn()
                ->get();

            foreach ($others as $other) {
                $this->assignTeacher->end($other, $yesterday, $actor);
            }

            $replaced += $others->isNotEmpty() ? 1 : 0;
        }

        if ($replaced > 0) {
            $warnings[] = (string) __('The lead teacher was replaced in :count offerings. The earlier assignments ended yesterday.', ['count' => $replaced]);
        }

        return $created;
    }

    /**
     * @param  array<int, array<string, mixed>>  $lessons
     * @return array<int, Timetable>
     */
    private function createDrafts(AcademicPeriod $period, GenerationProblem $problem, array $lessons): array
    {
        $bySection = [];

        foreach ($lessons as $lesson) {
            $sectionId = $problem->requirements[$lesson['requirement_id']]['section_id'] ?? null;

            if ($sectionId !== null) {
                $bySection[$sectionId][] = $lesson;
            }
        }

        $blocks = TimetableBlock::query()
            ->whereIn('id', array_values($problem->blocks))
            ->get()
            ->keyBy('id');

        $timetables = [];

        foreach ($bySection as $sectionId => $sectionLessons) {
            $section = AcademicCycleSection::query()->findOrFail($sectionId);
            $timetable = $this->createDraft($period, $section);

            $slots = [];

            foreach ($sectionLessons as $lesson) {
                $blockId = $problem->blocks[$lesson['block_id']];
                $slots[$blockId][] = $lesson;
            }

            foreach ($slots as $blockId => $blockLessons) {
                /** @var TimetableBlock $block */
                $block = $blocks[$blockId];

                $slot = $this->timeSlots->createTimeSlot([
                    'timetable_id' => $timetable->id,
                    'start_time' => $block->start_time,
                    'stop_time' => $block->stop_time,
                    'recurrence_weekdays' => array_values(array_unique(array_map(fn (array $lesson): int => (int) $lesson['day'], $blockLessons))),
                ]);

                foreach ($blockLessons as $lesson) {
                    $this->timeSlots->placeRecord(
                        $slot,
                        (int) $lesson['day'],
                        'subject',
                        $problem->requirements[$lesson['requirement_id']]['subject_id'],
                    );
                }
            }

            $timetables[] = $timetable;
        }

        return $timetables;
    }

    /**
     * Start a draft for the section, as the next revision when it has timetables already.
     */
    private function createDraft(AcademicPeriod $period, AcademicCycleSection $section): Timetable
    {
        $latest = Timetable::query()
            ->where('academic_period_id', $period->id)
            ->where('academic_cycle_section_id', $section->id)
            ->orderByDesc('revision')
            ->first();

        return Timetable::create([
            'name' => $section->displayName().' · '.school_today()->format('Y-m-d'),
            'description' => __('Generated by the timetable generator.'),
            'status' => TimetableStatus::Draft,
            'revision' => ($latest->revision ?? 0) + 1,
            'academic_period_id' => $period->id,
            'academic_cycle_section_id' => $section->id,
            'revision_of_id' => $latest?->id,
        ]);
    }
}
