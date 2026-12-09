<?php

namespace App\Reports;

use App\Contracts\Report;
use App\Services\Timetable\TeacherSchedules;
use Illuminate\Support\Collection;

/**
 * Every lesson each teacher teaches in the published timetables, day by day.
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
     * Get the column headings, in order.
     *
     * @return array<int, string>
     */
    public function columns(): array
    {
        return [__('Teacher'), __('Day'), __('Starts'), __('Ends'), __('Lesson'), __('Timetable')];
    }

    /**
     * Build the rows of the report.
     *
     * A teacher with a running assignment but no lesson in a published
     * timetable still gets one row, so the gap is visible.
     *
     * @param  array<string, mixed>  $parameters
     * @return Collection<int, array<int, mixed>>
     */
    public function rows(array $parameters = []): Collection
    {
        $schoolId = (int) ($parameters['school_id'] ?? current_school_id());
        $teacherId = isset($parameters['user_id']) ? (int) $parameters['user_id'] : null;

        /** @var Collection<int, array<int, mixed>> $rows */
        $rows = new Collection;

        foreach ($this->schedules->of($schoolId, $teacherId) as $schedule) {
            $name = $schedule['teacher']->name;

            if ($schedule['days'] === []) {
                $rows->push([$name, null, null, null, __('No lesson in a published timetable'), null]);

                continue;
            }

            foreach ($schedule['days'] as $day) {
                foreach ($day['lessons'] as $lesson) {
                    $rows->push([$name, $day['weekday'], $lesson['start'], $lesson['stop'], $lesson['name'], $lesson['timetable']]);
                }
            }
        }

        return $rows;
    }
}
