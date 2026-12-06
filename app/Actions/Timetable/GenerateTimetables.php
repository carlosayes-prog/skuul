<?php

namespace App\Actions\Timetable;

use App\Actions\Audit\RecordAuditEvent;
use App\Enums\AuditAction;
use App\Enums\TeacherSelectionMode;
use App\Enums\TimetableGenerationStatus;
use App\Exceptions\InvalidValueException;
use App\Exceptions\TimetableSolverException;
use App\Models\AcademicPeriod;
use App\Models\TimetableGenerationRun;
use App\Models\User;
use App\Services\Timetable\Generation\SolverClient;
use App\Services\Timetable\Generation\TimetableProblemBuilder;
use Illuminate\Support\Facades\DB;

/**
 * Generate draft timetables for an academic period.
 *
 * Every attempt leaves a run behind, so the school can read what the solver
 * said and what the generator left out.
 */
class GenerateTimetables
{
    public function __construct(
        private TimetableProblemBuilder $builder,
        private SolverClient $solver,
        private ApplyGeneratedTimetables $applier,
        private RecordAuditEvent $auditor,
    ) {}

    /**
     * Ask the solver for a schedule and save it as drafts.
     *
     * @throws InvalidValueException when the period is closed
     * @throws TimetableSolverException when the solver cannot be reached; the failed run is kept
     */
    public function generate(
        AcademicPeriod $period,
        TeacherSelectionMode $mode,
        ?int $timeLimitSeconds = null,
        ?User $actor = null,
    ): TimetableGenerationRun {
        if ($period->isClosed()) {
            throw new InvalidValueException(__('The academic period is closed. Reopen it before you generate timetables.'));
        }

        $problem = $this->builder->build($period, $mode, $timeLimitSeconds);
        $actor ??= auth()->user();

        if ($problem->isEmpty()) {
            return $this->recordRun($period, $mode, $actor, TimetableGenerationStatus::Failed, null, 0, [], $problem->warnings);
        }

        $limit = (int) $problem->payload['options']['time_limit_seconds'];

        try {
            $solution = $this->solver->solve($problem->payload);
        } catch (TimetableSolverException $exception) {
            $this->recordRun($period, $mode, $actor, TimetableGenerationStatus::Failed, null, $limit, [], [...$problem->warnings, $exception->getMessage()]);

            throw $exception;
        }

        if (!in_array($solution['status'], ['optimal', 'feasible'], true)) {
            $status = $solution['status'] === 'infeasible' ? TimetableGenerationStatus::Infeasible : TimetableGenerationStatus::Failed;

            return $this->recordRun($period, $mode, $actor, $status, $solution['status'], $limit, $solution['metrics'], [...$problem->warnings, ...$solution['diagnostics']]);
        }

        return DB::transaction(function () use ($period, $mode, $actor, $problem, $solution, $limit): TimetableGenerationRun {
            $result = $this->applier->apply($period, $problem, $solution['lessons'], $mode, $actor);

            $run = $this->recordRun(
                $period,
                $mode,
                $actor,
                TimetableGenerationStatus::Succeeded,
                $solution['status'],
                $limit,
                $solution['metrics'],
                [...$problem->warnings, ...$result['warnings'], ...$solution['diagnostics']],
                array_map(fn ($timetable): int => $timetable->id, $result['timetables']),
            );

            $this->auditor->record(
                AuditAction::TimetableGenerated,
                $run,
                [
                    'academic_period_id' => $period->id,
                    'teacher_mode' => $mode->value,
                    'solver_status' => $solution['status'],
                    'timetables' => count($result['timetables']),
                    'assignments_created' => $result['assignments'],
                ],
                $actor,
            );

            return $run;
        });
    }

    /**
     * Keep a record of the attempt.
     *
     * @param  array<string, int>  $metrics
     * @param  array<int, string>  $diagnostics
     * @param  array<int, int>  $timetableIds
     */
    private function recordRun(
        AcademicPeriod $period,
        TeacherSelectionMode $mode,
        ?User $actor,
        TimetableGenerationStatus $status,
        ?string $solverStatus,
        int $timeLimitSeconds,
        array $metrics,
        array $diagnostics,
        array $timetableIds = [],
    ): TimetableGenerationRun {
        return TimetableGenerationRun::create([
            'school_id' => $period->school_id,
            'academic_period_id' => $period->id,
            'requested_by' => $actor?->id,
            'teacher_mode' => $mode,
            'status' => $status,
            'solver_status' => $solverStatus,
            'time_limit_seconds' => $timeLimitSeconds,
            'metrics' => $metrics,
            'diagnostics' => $diagnostics,
            'timetable_ids' => $timetableIds,
        ]);
    }
}
