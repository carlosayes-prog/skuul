<?php

namespace App\Livewire;

use App\Actions\Timetable\GenerateTimetables;
use App\Enums\TeacherSelectionMode;
use App\Exceptions\ApplicationException;
use App\Models\AcademicPeriod;
use App\Models\TimetableGenerationRun;
use Illuminate\Support\Facades\Gate;
use Illuminate\View\View;
use Livewire\Component;

/**
 * Ask for draft timetables for the working academic period and read how each attempt went.
 */
class TimetableGeneratorForm extends Component
{
    public string $teacherMode = 'assigned';

    public int $timeLimit = 30;

    public function mount(): void
    {
        $this->failIfNotAllowed();
        $this->timeLimit = (int) config('timetable.time_limit_seconds');
    }

    public function generate(GenerateTimetables $generateTimetables): void
    {
        $this->failIfNotAllowed();

        $this->validate([
            'teacherMode' => ['required', 'in:'.implode(',', array_column(TeacherSelectionMode::cases(), 'value'))],
            'timeLimit' => ['required', 'integer', 'min:1', 'max:'.(int) config('timetable.max_time_limit_seconds')],
        ]);

        $period = $this->period();

        if ($period === null) {
            $this->addError('generate', __('Choose an academic period first.'));

            return;
        }

        try {
            $run = $generateTimetables->generate($period, TeacherSelectionMode::from($this->teacherMode), $this->timeLimit, auth()->user());
        } catch (ApplicationException $exception) {
            $this->addError('generate', $exception->getMessage());

            return;
        }

        session()->flash($run->status->value === 'succeeded' ? 'success' : 'info', $run->status->label().'.');
    }

    public function render(): View
    {
        $period = $this->period();

        return view('livewire.timetable-generator-form', [
            'period' => $period,
            'modes' => TeacherSelectionMode::cases(),
            'runs' => $period === null ? collect() : TimetableGenerationRun::query()
                ->inSchool($period->school_id)
                ->where('academic_period_id', $period->id)
                ->with('requester')
                ->latest('id')
                ->limit(5)
                ->get(),
        ]);
    }

    private function period(): ?AcademicPeriod
    {
        $id = current_academic_period_id();

        return $id === null ? null : AcademicPeriod::query()->find($id);
    }

    private function failIfNotAllowed(): void
    {
        Gate::allowIf(fn ($user): bool => $user->can('generate timetable'));
    }
}
