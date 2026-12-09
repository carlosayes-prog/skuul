<?php

namespace App\Services\Timetable;

use App\Models\TeachingAssignment;
use App\Models\User;
use Illuminate\Database\Eloquent\Collection as EloquentCollection;
use Illuminate\Support\Collection;

/**
 * Gather the weekly lessons of the teachers of one school.
 *
 * Both the report and the printed sheets read from here, so they never differ.
 */
class TeacherSchedules
{
    public function __construct(private PersonalWeek $week) {}

    /**
     * Get the teachers who have a running assignment, by name.
     *
     * @return EloquentCollection<int, User>
     */
    public function teachers(int $schoolId, ?int $teacherId = null): EloquentCollection
    {
        return User::query()
            ->whereIn('id', TeachingAssignment::inSchool($schoolId)
                ->runningOn()
                ->when($teacherId !== null, fn ($query) => $query->where('user_id', $teacherId))
                ->select('user_id'))
            ->orderBy('name')
            ->get();
    }

    /**
     * Get the lessons of each teacher in the published timetables in use.
     *
     * A teacher with no lesson there still appears, with no days.
     *
     * @return Collection<int, array{teacher: User, days: array<int, array{weekday: string, lessons: list<array{start: string, stop: string, name: string, kind: string, teachers: array<int, string>, timetable: string}>}>}>
     */
    public function of(int $schoolId, ?int $teacherId = null): Collection
    {
        return $this->teachers($schoolId, $teacherId)
            ->map(fn (User $teacher): array => [
                'teacher' => $teacher,
                'days' => $this->week->of($this->week->timetablesOfTeacher($teacher, $schoolId), $teacher, lessonsOnly: true),
            ])
            ->values()
            ->toBase();
    }
}
