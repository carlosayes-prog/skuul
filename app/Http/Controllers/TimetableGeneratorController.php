<?php

namespace App\Http\Controllers;

use Illuminate\View\View;

/**
 * Pages of the timetable generator. The permissions are checked by the routes.
 */
class TimetableGeneratorController extends Controller
{
    public function index(): View
    {
        return view('pages.timetable.generator.index');
    }

    public function blocks(): View
    {
        return view('pages.timetable.generator.blocks');
    }

    public function teacherRules(): View
    {
        return view('pages.timetable.generator.teacher-rules');
    }

    public function offeringRules(): View
    {
        return view('pages.timetable.generator.offering-rules');
    }
}
