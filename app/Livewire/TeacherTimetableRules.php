<?php

namespace App\Livewire;

use App\Enums\Role;
use App\Models\AcademicLevel;
use App\Models\Subject;
use App\Models\TeacherEligibility;
use App\Models\TeacherUnavailability;
use App\Models\TeacherWorkloadLimit;
use App\Models\TimetableBlock;
use App\Models\User;
use Illuminate\Support\Facades\Gate;
use Illuminate\View\View;
use Livewire\Component;

/**
 * Set what each teacher can teach, when they cannot, and how much they may take.
 */
class TeacherTimetableRules extends Component
{
    public ?int $teacherId = null;

    public ?int $weekdayId = 1;

    public ?int $blockId = null;

    public ?int $subjectId = null;

    public ?int $levelId = null;

    public ?int $maxPerDay = null;

    public ?int $maxPerWeek = null;

    public function mount(): void
    {
        $this->failIfNotAllowed();
    }

    public function updatedTeacherId(): void
    {
        $limit = $this->teacherId === null ? null : TeacherWorkloadLimit::query()->inSchool()->where('user_id', $this->teacherId)->first();
        $this->maxPerDay = $limit?->max_periods_per_day;
        $this->maxPerWeek = $limit?->max_periods_per_week;
    }

    public function addUnavailability(): void
    {
        $teacher = $this->teacherOrFail();

        $this->validate([
            'weekdayId' => ['required', 'integer', 'in:'.implode(',', config('timetable.days'))],
            'blockId' => ['nullable', 'integer'],
        ]);

        $blockId = $this->blockId ?: null;

        if ($blockId !== null && !TimetableBlock::query()->inSchool()->whereKey($blockId)->exists()) {
            $this->addError('blockId', __('Choose a block of this school.'));

            return;
        }

        TeacherUnavailability::firstOrCreate([
            'school_id' => current_school_id(),
            'user_id' => $teacher->id,
            'weekday_id' => $this->weekdayId,
            'timetable_block_id' => $blockId,
        ]);
    }

    public function removeUnavailability(int $id): void
    {
        $teacher = $this->teacherOrFail();

        TeacherUnavailability::query()->inSchool()->where('user_id', $teacher->id)->whereKey($id)->delete();
    }

    public function saveLimits(): void
    {
        $teacher = $this->teacherOrFail();

        $this->maxPerDay = $this->maxPerDay ?: null;
        $this->maxPerWeek = $this->maxPerWeek ?: null;

        $this->validate([
            'maxPerDay' => ['nullable', 'integer', 'min:1', 'max:20'],
            'maxPerWeek' => ['nullable', 'integer', 'min:1', 'max:100'],
        ]);

        TeacherWorkloadLimit::updateOrCreate(
            ['school_id' => current_school_id(), 'user_id' => $teacher->id],
            ['max_periods_per_day' => $this->maxPerDay, 'max_periods_per_week' => $this->maxPerWeek],
        );

        session()->flash('success', __('Limits saved.'));
    }

    public function addEligibility(): void
    {
        $teacher = $this->teacherOrFail();

        $this->levelId = $this->levelId ?: null;

        $this->validate(['subjectId' => ['required', 'integer']]);

        if (!Subject::query()->inSchool()->whereKey($this->subjectId)->exists()) {
            $this->addError('subjectId', __('Choose a subject this school teaches.'));

            return;
        }

        if ($this->levelId !== null && !AcademicLevel::query()->where('school_id', current_school_id())->whereKey($this->levelId)->exists()) {
            $this->addError('levelId', __('Choose a level of this school.'));

            return;
        }

        TeacherEligibility::firstOrCreate([
            'school_id' => current_school_id(),
            'user_id' => $teacher->id,
            'subject_id' => $this->subjectId,
            'academic_level_id' => $this->levelId,
        ]);
    }

    public function removeEligibility(int $id): void
    {
        $teacher = $this->teacherOrFail();

        TeacherEligibility::query()->inSchool()->where('user_id', $teacher->id)->whereKey($id)->delete();
    }

    public function render(): View
    {
        $teacher = $this->teacherId === null ? null : $this->findTeacher($this->teacherId);

        return view('livewire.teacher-timetable-rules', [
            'teachers' => User::ofSchool()->role(Role::Teacher->value)->orderBy('users.name')->get(['users.id', 'users.name']),
            'teacher' => $teacher,
            'subjects' => Subject::query()->inSchool()->orderBy('name')->get(['id', 'name']),
            'levels' => AcademicLevel::query()->where('school_id', current_school_id())->orderBy('name')->get(['id', 'name']),
            'blocks' => TimetableBlock::query()->inSchool()->orderBy('start_time')->get(),
            'days' => config('timetable.days'),
            'unavailabilities' => $teacher === null ? collect() : TeacherUnavailability::query()->inSchool()->where('user_id', $teacher->id)->with('block')->orderBy('weekday_id')->get(),
            'eligibilities' => $teacher === null ? collect() : TeacherEligibility::query()->inSchool()->where('user_id', $teacher->id)->get(),
        ]);
    }

    /**
     * Get the chosen teacher, who must work in this school as a teacher.
     */
    private function teacherOrFail(): User
    {
        $this->failIfNotAllowed();

        $teacher = $this->teacherId === null ? null : $this->findTeacher($this->teacherId);

        abort_if($teacher === null, 422, __('Choose a teacher of this school.'));

        return $teacher;
    }

    private function findTeacher(int $id): ?User
    {
        return User::ofSchool()->role(Role::Teacher->value)->where('users.id', $id)->first();
    }

    private function failIfNotAllowed(): void
    {
        Gate::allowIf(fn ($user): bool => $user->can('manage timetable rules'));
    }
}
