@extends('layouts.app', ['breadcrumbs' => [
    ['href' => route('dashboard'), 'text' => 'Dashboard'],
    ['href' => route('timetables.index'), 'text' => 'Timetables'],
    ['href' => route('timetable-blocks.index'), 'text' => 'School day', 'active'],
]])

@section('title', __('School day'))
@section('page_heading', __('School day'))

@section('content')
    @livewire('timetable-blocks-manager')
@endsection
