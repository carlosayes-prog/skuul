<?php

namespace App\Models;

use App\Enums\TimetableBlockKind;
use App\Traits\InSchool;
use Database\Factories\TimetableBlockFactory;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One block of the school day: a lesson period or a break.
 *
 * The blocks are the template the timetable generator fills. A block with an
 * academic level belongs to that level only. A block without one applies to
 * every level.
 *
 * @property TimetableBlockKind $kind
 * @property string $name
 * @property string $start_time
 * @property string $stop_time
 * @property int $position
 * @property int|null $academic_level_id
 * @property int $school_id
 */
class TimetableBlock extends Model
{
    /** @use HasFactory<TimetableBlockFactory> */
    use HasFactory;

    use InSchool;

    protected $fillable = [
        'school_id',
        'academic_level_id',
        'name',
        'kind',
        'start_time',
        'stop_time',
        'position',
    ];

    /**
     * @var array<string, string>
     */
    protected $casts = [
        'kind' => TimetableBlockKind::class,
        'position' => 'integer',
    ];

    /**
     * Read the start as HH:MM, however the database returns a time.
     *
     * @return Attribute<string, string>
     */
    protected function startTime(): Attribute
    {
        return Attribute::get(fn (string $value): string => substr($value, 0, 5));
    }

    /**
     * Read the end as HH:MM, however the database returns a time.
     *
     * @return Attribute<string, string>
     */
    protected function stopTime(): Attribute
    {
        return Attribute::get(fn (string $value): string => substr($value, 0, 5));
    }

    /**
     * @return BelongsTo<AcademicLevel, $this>
     */
    public function academicLevel(): BelongsTo
    {
        return $this->belongsTo(AcademicLevel::class);
    }

    /**
     * Check if the block is a period a lesson can take.
     */
    public function holdsLessons(): bool
    {
        return $this->kind === TimetableBlockKind::Lesson;
    }
}
