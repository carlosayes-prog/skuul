<?php

namespace App\Models;

use App\Traits\InSchool;
use Database\Factories\TeacherWorkloadLimitFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * How many lesson periods a teacher may take in a day and in a week.
 *
 * An empty limit means no limit.
 *
 * @property int $user_id
 * @property int|null $max_periods_per_day
 * @property int|null $max_periods_per_week
 * @property int $school_id
 */
class TeacherWorkloadLimit extends Model
{
    /** @use HasFactory<TeacherWorkloadLimitFactory> */
    use HasFactory;

    use InSchool;

    protected $fillable = [
        'school_id',
        'user_id',
        'max_periods_per_day',
        'max_periods_per_week',
    ];

    /**
     * @var array<string, string>
     */
    protected $casts = [
        'max_periods_per_day' => 'integer',
        'max_periods_per_week' => 'integer',
    ];

    /**
     * @return BelongsTo<User, $this>
     */
    public function teacher(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }
}
