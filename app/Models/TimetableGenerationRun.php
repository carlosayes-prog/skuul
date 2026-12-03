<?php

namespace App\Models;

use App\Enums\TeacherSelectionMode;
use App\Enums\TimetableGenerationStatus;
use App\Traits\InSchool;
use Database\Factories\TimetableGenerationRunFactory;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One attempt to generate the timetables of an academic period.
 *
 * It keeps what was asked, how it ended, the notes the solver and the
 * generator left, and the draft timetables it created.
 *
 * @property TeacherSelectionMode $teacher_mode
 * @property TimetableGenerationStatus $status
 * @property string|null $solver_status
 * @property int $time_limit_seconds
 * @property array<string, int>|null $metrics
 * @property array<int, string>|null $diagnostics
 * @property array<int, int>|null $timetable_ids
 * @property int $academic_period_id
 * @property int|null $requested_by
 * @property int $school_id
 */
class TimetableGenerationRun extends Model
{
    /** @use HasFactory<TimetableGenerationRunFactory> */
    use HasFactory;

    use InSchool;

    protected $fillable = [
        'school_id',
        'academic_period_id',
        'requested_by',
        'teacher_mode',
        'status',
        'solver_status',
        'time_limit_seconds',
        'metrics',
        'diagnostics',
        'timetable_ids',
    ];

    /**
     * @var array<string, string>
     */
    protected $casts = [
        'teacher_mode' => TeacherSelectionMode::class,
        'status' => TimetableGenerationStatus::class,
        'time_limit_seconds' => 'integer',
        'metrics' => 'array',
        'diagnostics' => 'array',
        'timetable_ids' => 'array',
    ];

    /**
     * @return BelongsTo<AcademicPeriod, $this>
     */
    public function academicPeriod(): BelongsTo
    {
        return $this->belongsTo(AcademicPeriod::class);
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function requester(): BelongsTo
    {
        return $this->belongsTo(User::class, 'requested_by');
    }

    /**
     * Get the draft timetables this run created.
     *
     * @return Collection<int, Timetable>
     */
    public function timetables(): Collection
    {
        return Timetable::query()
            ->whereKey($this->timetable_ids ?? [])
            ->with('academicCycleSection')
            ->orderBy('name')
            ->get();
    }
}
