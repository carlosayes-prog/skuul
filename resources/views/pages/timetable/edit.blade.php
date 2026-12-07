@extends('layouts.app', ['breadcrumbs' => [
        ['href'=> route('dashboard'), 'text'=> 'Dashboard'],
        ['href'=> route('timetables.index'), 'text'=> 'Timetables' , ],
        ['href'=> route('timetables.edit', $timetable->id), 'text'=> "Edit $timetable->name" , 'active']
]])
@section('title',  __('Edit :name', ['name' => $timetable->name]))

@section('page_heading',  __('Edit :name', ['name' => $timetable->name]))

@section('content')
    @livewire('edit-timetable-form', ['timetable' => $timetable])
@endsection
