@extends('layouts.app', ['breadcrumbs' => [
    ['href' => route('dashboard'), 'text' => 'Dashboard'],
    ['href' => route('timetables.index'), 'text' => 'Timetables'],
    ['href' => route('timetable-generator.index'), 'text' => 'Generate timetables', 'active'],
]])

@section('title', __('Generate timetables'))
@section('page_heading', __('Generate timetables'))

@section('content')
    @livewire('timetable-generator-form')
@endsection
