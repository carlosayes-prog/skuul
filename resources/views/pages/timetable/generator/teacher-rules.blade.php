@extends('layouts.app', ['breadcrumbs' => [
    ['href' => route('dashboard'), 'text' => 'Dashboard'],
    ['href' => route('timetables.index'), 'text' => 'Timetables'],
    ['href' => route('timetable-teacher-rules.index'), 'text' => 'Teacher rules', 'active'],
]])

@section('title', __('Teacher rules'))
@section('page_heading', __('Teacher rules'))

@section('content')
    @livewire('teacher-timetable-rules')
@endsection
