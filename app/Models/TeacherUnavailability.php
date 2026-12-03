<?php

namespace App\Models;

use App\Traits\InSchool;
use Database\Factories\TeacherUnavailabilityFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A time a teacher cannot teach: one block of a weekday, or all of it.
 *
 * @property int $user_id
 * @property int $weekday_id
 * @property int|null $timetable_block_id
 * @property int $school_id
 */
class TeacherUnavailability extends Model
{
    /** @use HasFactory<TeacherUnavailabilityFactory> */
    use HasFactory;

    use InSchool;

    protected $fillable = [
        'school_id',
        'user_id',
        'weekday_id',
        'timetable_block_id',
    ];

    /**
     * @return BelongsTo<User, $this>
     */
    public function teacher(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    /**
     * @return BelongsTo<Weekday, $this>
     */
    public function weekday(): BelongsTo
    {
        return $this->belongsTo(Weekday::class);
    }

    /**
     * @return BelongsTo<TimetableBlock, $this>
     */
    public function block(): BelongsTo
    {
        return $this->belongsTo(TimetableBlock::class, 'timetable_block_id');
    }

    /**
     * Check if the teacher cannot teach on the weekday at all.
     */
    public function coversTheWholeDay(): bool
    {
        return $this->timetable_block_id === null;
    }
}
