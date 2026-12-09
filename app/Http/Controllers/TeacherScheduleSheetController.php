<?php

namespace App\Http\Controllers;

use App\Models\Timetable;
use App\Services\Print\PrintService;
use App\Services\Timetable\TeacherSchedules;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

/**
 * Print the weekly schedule of each teacher, one sheet per teacher.
 */
class TeacherScheduleSheetController extends Controller
{
    /**
     * Show the sheets of every teacher, or of the one named by `teacher`.
     */
    public function show(Request $request, TeacherSchedules $schedules): Response
    {
        $this->authorize('viewAny', Timetable::class);

        $data = $request->validate(['teacher' => ['nullable', 'integer']]);
        $teacherId = isset($data['teacher']) ? (int) $data['teacher'] : null;

        $sheets = $schedules->of((int) current_school_id(), $teacherId);

        abort_if($teacherId !== null && $sheets->isEmpty(), 404);

        return PrintService::page('pages.timetable.teacher-sheets', ['sheets' => $sheets]);
    }
}
