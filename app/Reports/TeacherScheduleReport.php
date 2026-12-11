<?php

namespace App\Reports;

use App\Contracts\Report;
use App\Models\Weekday;
use App\Services\Timetable\TeacherSchedules;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;

/**
 * Every lesson each teacher teaches in the published timetables, as a weekly grid.
 */
class TeacherScheduleReport implements Report
{
    public function __construct(private TeacherSchedules $schedules) {}

    /**
     * Get the name people choose the report by.
     */
    public function key(): string
    {
        return 'teacher-schedule';
    }

    /**
     * Get the permission a person needs to ask for and read this report.
     */
    public function permission(): string
    {
        return 'read timetable';
    }

    /**
     * Get the title to print at the top.
     */
    public function title(): string
    {
        return __('Teacher schedule');
    }

    /**
     * Get the column headings: the teacher, the time, then one column a teaching day.
     *
     * @return array<int, string>
     */
    public function columns(): array
    {
        return [
            __('Teacher'),
            __('Time'),
            ...$this->teachingDays()->map(fn (Weekday $weekday): string => $this->dayName($weekday))->all(),
            __('Other days'),
        ];
    }

    /**
     * Build the rows of the report, laid out like a weekly timetable.
     *
     * Each teacher gets one row per time slot, with the lessons under the day
     * they happen. A teacher with a running assignment but no lesson in a
     * published timetable still gets one row, so the gap is visible.
     *
     * @param  array<string, mixed>  $parameters
     * @return Collection<int, array<int, mixed>>
     */
    public function rows(array $parameters = []): Collection
    {
        $schoolId = (int) ($parameters['school_id'] ?? current_school_id());
        $teacherId = isset($parameters['user_id']) ? (int) $parameters['user_id'] : null;
        $teachingDays = $this->teachingDays();

        /** @var Collection<int, array<int, mixed>> $rows */
        $rows = new Collection;

        foreach ($this->schedules->of($schoolId, $teacherId) as $schedule) {
            $name = $schedule['teacher']->name;
            $slots = [];

            foreach ($schedule['days'] as $day) {
                foreach ($day['lessons'] as $lesson) {
                    $slots[$lesson['start'].' – '.$lesson['stop']][$day['weekday']][] = $lesson['name'].' ('.$lesson['timetable'].')';
                }
            }

            if ($slots === []) {
                $rows->push([$name, __('No lesson in a published timetable'), ...array_fill(0, $teachingDays->count() + 1, null)]);

                continue;
            }

            ksort($slots);

            foreach ($slots as $time => $byDay) {
                $cells = $teachingDays
                    ->map(fn (Weekday $weekday): ?string => isset($byDay[$weekday->name]) ? implode('; ', $byDay[$weekday->name]) : null)
                    ->all();

                $others = collect($byDay)
                    ->except($teachingDays->pluck('name')->all())
                    ->map(fn (array $lessons, string $weekday): string => $weekday.': '.implode('; ', $lessons))
                    ->implode(' | ');

                $rows->push([$name, $time, ...$cells, $others === '' ? null : $others]);
            }
        }

        return $rows;
    }

    /**
     * Get the weekdays the school teaches on, in week order.
     *
     * @return Collection<int, Weekday>
     */
    private function teachingDays(): Collection
    {
        return Weekday::query()->whereIn('id', config('timetable.days'))->orderBy('id')->get()->toBase();
    }

    /**
     * Get the name of the weekday in the language of the school.
     */
    private function dayName(Weekday $weekday): string
    {
        return Str::ucfirst(now()->startOfWeek()->addDays($weekday->id - 1)->translatedFormat('l'));
    }
}
