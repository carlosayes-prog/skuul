<?php

namespace App\Livewire;

use App\Enums\TimetableBlockKind;
use App\Models\AcademicLevel;
use App\Models\TimetableBlock;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use Livewire\Component;

/**
 * Set up the periods and breaks of the school day.
 */
class TimetableBlocksManager extends Component
{
    public string $name = '';

    public string $kind = 'lesson';

    public string $startTime = '';

    public string $stopTime = '';

    public ?int $academicLevelId = null;

    public function mount(): void
    {
        $this->failIfNotAllowed();
    }

    public function add(): void
    {
        $this->failIfNotAllowed();

        $this->academicLevelId = $this->academicLevelId ?: null;

        $this->validate([
            'name' => ['required', 'string', 'max:100'],
            'kind' => ['required', Rule::enum(TimetableBlockKind::class)],
            'startTime' => ['required', 'date_format:H:i'],
            'stopTime' => ['required', 'date_format:H:i', 'after:startTime'],
            'academicLevelId' => ['nullable', Rule::exists('academic_levels', 'id')->where('school_id', current_school_id())],
        ]);

        $overlaps = TimetableBlock::query()
            ->inSchool()
            ->where('start_time', '<', $this->stopTime)
            ->where('stop_time', '>', $this->startTime)
            ->exists();

        if ($overlaps) {
            $this->addError('startTime', __('This time overlaps another block. Blocks of one school day cannot overlap.'));

            return;
        }

        TimetableBlock::create([
            'school_id' => current_school_id(),
            'academic_level_id' => $this->academicLevelId,
            'name' => trim($this->name),
            'kind' => $this->kind,
            'start_time' => $this->startTime,
            'stop_time' => $this->stopTime,
            'position' => (int) TimetableBlock::query()->inSchool()->max('position') + 1,
        ]);

        $this->reset('name', 'startTime', 'stopTime');
        session()->flash('success', __('Block added.'));
    }

    public function remove(int $blockId): void
    {
        $this->failIfNotAllowed();

        TimetableBlock::query()->inSchool()->whereKey($blockId)->delete();
    }

    public function render(): View
    {
        return view('livewire.timetable-blocks-manager', [
            'blocks' => TimetableBlock::query()->inSchool()->with('academicLevel')->orderBy('start_time')->get(),
            'levels' => AcademicLevel::query()->where('school_id', current_school_id())->orderBy('name')->get(['id', 'name']),
            'kinds' => TimetableBlockKind::cases(),
        ]);
    }

    private function failIfNotAllowed(): void
    {
        Gate::allowIf(fn ($user): bool => $user->can('manage timetable rules'));
    }
}
