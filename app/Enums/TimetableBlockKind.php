<?php

namespace App\Enums;

/**
 * What one block of the school day holds.
 */
enum TimetableBlockKind: string
{
    /**
     * A period a lesson can take.
     */
    case Lesson = 'lesson';

    /**
     * A break, such as recess or lunch. No lesson goes here.
     */
    case Recess = 'recess';

    public function label(): string
    {
        return match ($this) {
            self::Lesson => __('Lesson'),
            self::Recess => __('Break'),
        };
    }

    /**
     * Get the name the timetable solver gives this kind.
     */
    public function solverKind(): string
    {
        return match ($this) {
            self::Lesson => 'class',
            self::Recess => 'break',
        };
    }
}
