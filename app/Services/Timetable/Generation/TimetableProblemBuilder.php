<?php

namespace App\Services\Timetable\Generation;

use App\Enums\AcademicStructureStatus;
use App\Enums\CourseOfferingStatus;
use App\Enums\Role;
use App\Enums\RosterMode;
use App\Enums\TeacherSelectionMode;
use App\Enums\TeachingRole;
use App\Enums\TimetableBlockKind;
use App\Models\AcademicCycleSection;
use App\Models\AcademicPeriod;
use App\Models\CourseOffering;
use App\Models\TeacherEligibility;
use App\Models\TeacherUnavailability;
use App\Models\TeacherWorkloadLimit;
use App\Models\TeachingAssignment;
use App\Models\TimetableBlock;
use App\Models\User;
use Illuminate\Support\Collection;

/**
 * Turn a school's rules and offerings into the problem the solver reads.
 *
 * Whatever cannot be scheduled is left out of the problem and named in the
 * warnings, so the school sees what it must fix.
 */
class TimetableProblemBuilder
{
    /**
     * Build the problem for one academic period.
     */
    public function build(AcademicPeriod $period, TeacherSelectionMode $mode, ?int $timeLimitSeconds = null): GenerationProblem
    {
        $schoolId = $period->school_id;
        $warnings = [];

        $blocks = TimetableBlock::query()
            ->inSchool($schoolId)
            ->orderBy('position')
            ->orderBy('start_time')
            ->get();

        if ($blocks->where('kind', TimetableBlockKind::Lesson)->isEmpty()) {
            return $this->empty([__('Set up the school day first: no lesson periods exist.')]);
        }

        $offerings = CourseOffering::query()
            ->inSchool($schoolId)
            ->where('academic_period_id', $period->id)
            ->where('status', CourseOfferingStatus::Active)
            ->where('planned_periods_per_week', '>', 0)
            ->with(['subject', 'academicLevel'])
            ->orderBy('id')
            ->get();

        $sections = AcademicCycleSection::query()
            ->inSchool($schoolId)
            ->where('academic_year_id', $period->academic_year_id)
            ->where('status', AcademicStructureStatus::Active)
            ->get()
            ->keyBy('id');

        $assigned = $this->assignedLeads($offerings, $schoolId);
        $eligible = $this->eligibleTeachers($offerings, $schoolId);

        $requirements = [];
        $requirementMap = [];
        $groupSections = [];
        $teacherIds = [];

        foreach ($offerings as $offering) {
            $label = $offering->qualifiedName();

            if (in_array($offering->roster_mode, [RosterMode::CombinedHomeSections, RosterMode::IndividualRoster], true)) {
                $warnings[] = __(':label was left out: offerings with a combined or individual roster are not scheduled yet.', ['label' => $label]);

                continue;
            }

            $sectionIds = array_values(array_filter(
                $offering->reachedSectionIds(),
                fn (int $id): bool => $sections->has($id),
            ));

            if ($sectionIds === []) {
                $warnings[] = __(':label was left out: it reaches no active section.', ['label' => $label]);

                continue;
            }

            $candidates = $this->candidatesFor($offering, $mode, $assigned, $eligible, $label, $warnings);

            if ($candidates === []) {
                continue;
            }

            $periods = (int) $offering->planned_periods_per_week;

            foreach ($sectionIds as $sectionId) {
                $id = "r{$offering->id}-{$sectionId}";

                $requirements[] = [
                    'id' => $id,
                    'group_id' => "g{$sectionId}",
                    'subject_id' => "s{$offering->subject_id}",
                    'periods_per_week' => $periods,
                    'max_per_day' => max(1, (int) $offering->max_periods_per_day),
                    'double_blocks' => min((int) $offering->double_periods, intdiv($periods, 2)),
                    'teacher_ids' => array_map(fn (int $teacher): string => "u{$teacher}", $candidates),
                    'teacher_key' => "o{$offering->id}",
                ];

                $requirementMap[$id] = [
                    'offering_id' => $offering->id,
                    'section_id' => $sectionId,
                    'subject_id' => $offering->subject_id,
                ];

                $groupSections[$sectionId] = true;
            }

            array_push($teacherIds, ...$candidates);
        }

        if ($requirements === []) {
            return $this->empty([...$warnings, __('There is nothing to schedule.')]);
        }

        $groups = [];

        foreach (array_keys($groupSections) as $sectionId) {
            /** @var AcademicCycleSection $section */
            $section = $sections[$sectionId];

            $groups[] = [
                'id' => "g{$sectionId}",
                'name' => $section->displayName(),
                'block_ids' => $blocks
                    ->filter(fn (TimetableBlock $block): bool => $block->holdsLessons()
                        && ($block->academic_level_id === null || $block->academic_level_id === $section->academic_level_id))
                    ->map(fn (TimetableBlock $block): string => "b{$block->id}")
                    ->values()
                    ->all(),
            ];
        }

        $emptyGroups = collect($groups)->filter(fn (array $group): bool => $group['block_ids'] === []);

        if ($emptyGroups->isNotEmpty()) {
            $names = $emptyGroups->pluck('name')->join(', ');

            return $this->empty([...$warnings, __('No lesson period applies to: :names. Add periods for their level.', ['names' => $names])]);
        }

        $block = fn (TimetableBlock $item): array => [
            'id' => "b{$item->id}",
            'start' => $item->start_time,
            'end' => $item->stop_time,
            'kind' => $item->kind->solverKind(),
        ];

        $payload = [
            'days' => array_values(config('timetable.days')),
            'blocks' => $blocks->map($block)->values()->all(),
            'groups' => $groups,
            'teachers' => $this->teachers(array_values(array_unique($teacherIds)), $schoolId),
            'requirements' => $requirements,
            'options' => [
                'time_limit_seconds' => $this->timeLimit($timeLimitSeconds),
                'workers' => (int) config('timetable.solver.workers'),
            ],
        ];

        return new GenerationProblem(
            $payload,
            $requirementMap,
            $blocks->mapWithKeys(fn (TimetableBlock $item): array => ["b{$item->id}" => $item->id])->all(),
            $warnings,
        );
    }

    /**
     * Keep the time limit between one second and the configured maximum.
     */
    private function timeLimit(?int $requested): int
    {
        $limit = $requested ?? (int) config('timetable.time_limit_seconds');

        return max(1, min($limit, (int) config('timetable.max_time_limit_seconds')));
    }

    /**
     * @param  array<int, string>  $warnings
     */
    private function empty(array $warnings): GenerationProblem
    {
        return new GenerationProblem([], [], [], $warnings);
    }

    /**
     * Get the lead teachers each offering has today.
     *
     * @param  Collection<int, CourseOffering>  $offerings
     * @return array<int, array<int, int>> offering id => teacher ids
     */
    private function assignedLeads(Collection $offerings, int $schoolId): array
    {
        return TeachingAssignment::query()
            ->inSchool($schoolId)
            ->whereIn('course_offering_id', $offerings->pluck('id'))
            ->where('role', TeachingRole::Lead)
            ->runningOn()
            ->get(['course_offering_id', 'user_id'])
            ->groupBy('course_offering_id')
            ->map(fn (Collection $rows): array => $rows->pluck('user_id')->map(fn ($id): int => (int) $id)->unique()->values()->all())
            ->all();
    }

    /**
     * Get the teachers cleared for each offering's subject and level.
     *
     * @param  Collection<int, CourseOffering>  $offerings
     * @return array<int, array<int, int>> offering id => teacher ids
     */
    private function eligibleTeachers(Collection $offerings, int $schoolId): array
    {
        $rows = TeacherEligibility::query()
            ->inSchool($schoolId)
            ->whereIn('subject_id', $offerings->pluck('subject_id')->unique())
            ->get();

        $teachers = User::ofSchool($schoolId)
            ->role(Role::Teacher->value)
            ->whereIn('users.id', $rows->pluck('user_id')->unique())
            ->pluck('users.id')
            ->map(fn ($id): int => (int) $id)
            ->all();

        $result = [];

        foreach ($offerings as $offering) {
            $result[$offering->id] = $rows
                ->filter(fn (TeacherEligibility $row): bool => $row->subject_id === $offering->subject_id
                    && ($row->academic_level_id === null || $row->academic_level_id === $offering->academic_level_id)
                    && in_array($row->user_id, $teachers, true))
                ->pluck('user_id')
                ->map(fn ($id): int => (int) $id)
                ->unique()
                ->values()
                ->all();
        }

        return $result;
    }

    /**
     * Decide who can teach an offering under the chosen mode.
     *
     * Lead teachers the offering already has are the only candidates in the
     * modes that keep them. When it has several, the solver picks one of them.
     *
     * @param  array<int, array<int, int>>  $assigned
     * @param  array<int, array<int, int>>  $eligible
     * @param  array<int, string>  $warnings
     * @return array<int, int>
     */
    private function candidatesFor(CourseOffering $offering, TeacherSelectionMode $mode, array $assigned, array $eligible, string $label, array &$warnings): array
    {
        $leads = $assigned[$offering->id] ?? [];
        $cleared = $eligible[$offering->id] ?? [];

        if ($mode !== TeacherSelectionMode::EligibleTeachers) {
            if ($leads !== []) {
                return $leads;
            }

            if ($mode === TeacherSelectionMode::FixedAssignments) {
                $warnings[] = (string) __(':label was left out: it has no lead teacher.', ['label' => $label]);

                return [];
            }
        }

        if ($cleared === []) {
            $warnings[] = (string) __(':label was left out: no teacher is cleared to teach :subject.', ['label' => $label, 'subject' => $offering->subject->name]);
        }

        return $cleared;
    }

    /**
     * Describe the teachers the solver may use, with their limits and days off.
     *
     * @param  array<int, int>  $ids
     * @return array<int, array<string, mixed>>
     */
    private function teachers(array $ids, int $schoolId): array
    {
        $limits = TeacherWorkloadLimit::query()->inSchool($schoolId)->whereIn('user_id', $ids)->get()->keyBy('user_id');
        $unavailable = TeacherUnavailability::query()->inSchool($schoolId)->whereIn('user_id', $ids)->get()->groupBy('user_id');
        $names = User::query()->whereIn('id', $ids)->pluck('name', 'id');

        return collect($ids)->map(function (int $id) use ($limits, $unavailable, $names): array {
            $limit = $limits->get($id);
            $off = [];

            foreach ($unavailable->get($id, []) as $row) {
                /** @var TeacherUnavailability $row */
                $off[$row->weekday_id] ??= [];
                $off[$row->weekday_id][] = $row->coversTheWholeDay() ? '*' : "b{$row->timetable_block_id}";
            }

            return [
                'id' => "u{$id}",
                'name' => (string) ($names[$id] ?? ''),
                'unavailable' => (object) array_map(fn (array $items): array => array_values(array_unique($items)), $off),
                'max_per_day' => $limit?->max_periods_per_day,
                'max_per_week' => $limit?->max_periods_per_week,
            ];
        })->all();
    }
}
