<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Timetable solver
    |--------------------------------------------------------------------------
    |
    | The generator sends the school's rules to a small service built on
    | OR-Tools CP-SAT (the timetable-solver folder) and reads the schedule
    | back. Set the token to the same value on both sides.
    |
    */

    'solver' => [
        'url' => env('TIMETABLE_SOLVER_URL', 'http://127.0.0.1:8000'),
        'token' => env('TIMETABLE_SOLVER_TOKEN'),
        // Seconds added to the time limit before the request itself gives up.
        'timeout_margin' => (int) env('TIMETABLE_SOLVER_TIMEOUT_MARGIN', 15),
        'workers' => (int) env('TIMETABLE_SOLVER_WORKERS', 8),
    ],

    /*
    |--------------------------------------------------------------------------
    | Teaching days
    |--------------------------------------------------------------------------
    |
    | ISO weekday numbers, Monday = 1, the same as the weekdays table.
    |
    */

    'days' => [1, 2, 3, 4, 5],

    'time_limit_seconds' => (int) env('TIMETABLE_TIME_LIMIT_SECONDS', 30),
    'max_time_limit_seconds' => (int) env('TIMETABLE_MAX_TIME_LIMIT_SECONDS', 300),

];
