@extends('layouts.app', ['breadcrumbs' => [
    ['href' => route('dashboard'), 'text' => 'Dashboard'],
    ['href' => route('timetables.index'), 'text' => 'Timetables'],
    ['href' => route('timetable-offering-rules.index'), 'text' => 'Offering rules', 'active'],
]])

@section('title', __('Offering rules'))
@section('page_heading', __('Offering rules'))

@section('content')
    @livewire('timetable-offering-rules')
@endsection
