<?php

namespace App\Services\Timetable\Generation;

/**
 * What the timetable solver is asked, and how to read its answer back into Skuul.
 *
 * The solver knows only text ids. The maps below turn them back into the
 * offerings, sections and blocks they stand for.
 */
final readonly class GenerationProblem
{
    /**
     * @param  array<string, mixed>  $payload  the JSON the solver receives
     * @param  array<string, array{offering_id: int, section_id: int, subject_id: int}>  $requirements  solver requirement id => the offering lesson it stands for
     * @param  array<string, int>  $blocks  solver block id => timetable block id
     * @param  array<int, string>  $warnings  what was left out of the problem, as sentences
     */
    public function __construct(
        public array $payload,
        public array $requirements,
        public array $blocks,
        public array $warnings,
    ) {}

    /**
     * Check if there is nothing to schedule.
     */
    public function isEmpty(): bool
    {
        return $this->requirements === [];
    }
}
