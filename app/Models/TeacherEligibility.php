<?php

namespace App\Models;

use App\Traits\InSchool;
use Database\Factories\TeacherEligibilityFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A subject a teacher is cleared to teach, at one academic level or at all of them.
 *
 * The timetable generator chooses among these teachers when the school does
 * not fix one for an offering.
 *
 * @property int $user_id
 * @property int $subject_id
 * @property int|null $academic_level_id
 * @property int $school_id
 */
class TeacherEligibility extends Model
{
    /** @use HasFactory<TeacherEligibilityFactory> */
    use HasFactory;

    use InSchool;

    protected $fillable = [
        'school_id',
        'user_id',
        'subject_id',
        'academic_level_id',
    ];

    /**
     * @return BelongsTo<User, $this>
     */
    public function teacher(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    /**
     * A subject is soft deleted, so a removed one still names itself here.
     *
     * @return BelongsTo<Subject, $this>
     */
    public function subject(): BelongsTo
    {
        return $this->belongsTo(Subject::class)->withTrashed();
    }

    /**
     * @return BelongsTo<AcademicLevel, $this>
     */
    public function academicLevel(): BelongsTo
    {
        return $this->belongsTo(AcademicLevel::class);
    }
}
