<?php

namespace App\Enums;

/**
 * How a timetable generation run ended.
 */
enum TimetableGenerationStatus: string
{
    /**
     * The solver found a schedule and draft timetables were created.
     */
    case Succeeded = 'succeeded';

    /**
     * The rules cannot all be met, so nothing was created.
     */
    case Infeasible = 'infeasible';

    /**
     * The run could not finish, for example because the solver was unreachable.
     */
    case Failed = 'failed';

    public function label(): string
    {
        return match ($this) {
            self::Succeeded => __('Drafts created'),
            self::Infeasible => __('No schedule fits the rules'),
            self::Failed => __('Could not finish'),
        };
    }
}
