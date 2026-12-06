<?php

namespace App\Livewire;

use App\Enums\CourseOfferingStatus;
use App\Models\CourseOffering;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\Gate;
use Illuminate\View\View;
use Livewire\Component;

/**
 * Set how many periods each offering takes a week, how many a day, and how many come as doubles.
 */
class TimetableOfferingRules extends Component
{
    /**
     * @var array<int, array{weekly: int|string|null, daily: int|string|null, doubles: int|string|null}>
     */
    public array $rules = [];

    public function mount(): void
    {
        $this->failIfNotAllowed();

        foreach ($this->offerings() as $offering) {
            $this->rules[$offering->id] = [
                'weekly' => $offering->planned_periods_per_week,
                'daily' => $offering->max_periods_per_day,
                'doubles' => $offering->double_periods,
            ];
        }
    }

    public function save(int $offeringId): void
    {
        $this->failIfNotAllowed();

        $offering = $this->offerings()->firstWhere('id', $offeringId);

        abort_if($offering === null, 404);

        $this->validate([
            "rules.{$offeringId}.weekly" => ['nullable', 'integer', 'min:1', 'max:80'],
            "rules.{$offeringId}.daily" => ['required', 'integer', 'min:1', 'max:20'],
            "rules.{$offeringId}.doubles" => ['required', 'integer', 'min:0', 'max:40'],
        ]);

        $rule = $this->rules[$offeringId];

        $offering->update([
            'planned_periods_per_week' => $rule['weekly'] === '' ? null : $rule['weekly'],
            'max_periods_per_day' => (int) $rule['daily'],
            'double_periods' => (int) $rule['doubles'],
        ]);

        session()->flash('success', __(':name saved.', ['name' => $offering->qualifiedName()]));
    }

    public function render(): View
    {
        return view('livewire.timetable-offering-rules', ['offerings' => $this->offerings()]);
    }

    /**
     * Get the offerings of the working period that a timetable can still use.
     *
     * @return Collection<int, CourseOffering>
     */
    private function offerings(): Collection
    {
        return CourseOffering::query()
            ->inSchool()
            ->where('academic_period_id', current_academic_period_id())
            ->where('status', '!=', CourseOfferingStatus::Archived)
            ->with(['subject', 'academicLevel'])
            ->get()
            ->sortBy(fn (CourseOffering $offering): string => $offering->qualifiedName())
            ->values();
    }

    private function failIfNotAllowed(): void
    {
        Gate::allowIf(fn ($user): bool => $user->can('manage timetable rules'));
    }
}
