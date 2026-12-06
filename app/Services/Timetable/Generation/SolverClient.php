<?php

namespace App\Services\Timetable\Generation;

use App\Exceptions\TimetableSolverException;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;

/**
 * Talk to the timetable solver service.
 */
class SolverClient
{
    /**
     * Send the problem and read the schedule back.
     *
     * @param  array<string, mixed>  $payload
     * @return array{status: string, lessons: array<int, array{requirement_id: string, group_id: string, subject_id: string, teacher_id: string, day: int, block_id: string}>, metrics: array<string, int>, diagnostics: array<int, string>}
     *
     * @throws TimetableSolverException when the solver cannot be reached or refuses the request
     */
    public function solve(array $payload): array
    {
        $timeLimit = (int) data_get($payload, 'options.time_limit_seconds', config('timetable.time_limit_seconds'));

        $request = Http::baseUrl(rtrim((string) config('timetable.solver.url'), '/'))
            ->acceptJson()
            ->asJson()
            ->timeout($timeLimit + (int) config('timetable.solver.timeout_margin'));

        $token = config('timetable.solver.token');

        if (filled($token)) {
            $request = $request->withToken((string) $token);
        }

        try {
            $response = $request->post('/solve', $payload);
        } catch (ConnectionException) {
            throw new TimetableSolverException(__('The timetable solver did not answer. Check that it is running and that TIMETABLE_SOLVER_URL points to it.'));
        }

        $this->failIfRefused($response);

        $body = $response->json();

        if (!is_array($body) || !is_string($body['status'] ?? null)) {
            throw new TimetableSolverException(__('The timetable solver sent an answer Skuul does not understand.'));
        }

        return [
            'status' => $body['status'],
            'lessons' => is_array($body['lessons'] ?? null) ? $body['lessons'] : [],
            'metrics' => is_array($body['metrics'] ?? null) ? $body['metrics'] : [],
            'diagnostics' => is_array($body['diagnostics'] ?? null) ? array_values(array_map('strval', $body['diagnostics'])) : [],
        ];
    }

    /**
     * @throws TimetableSolverException
     */
    private function failIfRefused(Response $response): void
    {
        if ($response->successful()) {
            return;
        }

        throw new TimetableSolverException(match ($response->status()) {
            401 => __('The timetable solver refused the token. Set TIMETABLE_SOLVER_TOKEN to the same value on both sides.'),
            422 => __('The timetable solver rejected the data: :reason', ['reason' => $this->describe($response->json('detail'))]),
            503 => __('The timetable solver is running without OR-Tools installed.'),
            default => __('The timetable solver failed with status :status.', ['status' => $response->status()]),
        });
    }

    /**
     * Turn the solver's list of validation errors into one sentence.
     */
    private function describe(mixed $detail): string
    {
        if (!is_array($detail)) {
            return __('unknown reason.');
        }

        $messages = [];

        foreach ($detail as $error) {
            $message = is_array($error) ? (string) ($error['msg'] ?? '') : (string) $error;
            $message = trim(str_replace('Value error, ', '', $message));

            if ($message !== '') {
                $messages[] = $message;
            }
        }

        return $messages === [] ? __('unknown reason.') : implode(' ', array_slice($messages, 0, 3));
    }
}
