<?php

namespace App\Enums;

/**
 * How the timetable generator decides who teaches an offering.
 */
enum TeacherSelectionMode: string
{
    /**
     * Use the lead teacher already assigned to each offering.
     */
    case FixedAssignments = 'assigned';

    /**
     * Pick, for each offering, among the teachers cleared to teach that subject.
     */
    case EligibleTeachers = 'eligible';

    /**
     * Keep a lead teacher already assigned, and pick among the cleared ones otherwise.
     */
    case AssignedThenEligible = 'assigned_then_eligible';

    public function label(): string
    {
        return match ($this) {
            self::FixedAssignments => __('Use the teachers already assigned'),
            self::EligibleTeachers => __('Choose among the teachers cleared for each subject'),
            self::AssignedThenEligible => __('Keep assigned teachers, choose for the rest'),
        };
    }

    public function description(): string
    {
        return match ($this) {
            self::FixedAssignments => __('Every offering needs one lead teacher. Offerings without one are left out and listed.'),
            self::EligibleTeachers => __('Teachers already assigned are ignored. The generator picks one cleared teacher per offering and assigns them. The lead teachers the offering had are replaced: their assignments end yesterday.'),
            self::AssignedThenEligible => __('An offering with lead teachers keeps them. An offering with none gets a cleared teacher, who is assigned.'),
        };
    }

    /**
     * Check if the generator may pick teachers the school has not assigned.
     */
    public function choosesTeachers(): bool
    {
        return $this !== self::FixedAssignments;
    }
}
