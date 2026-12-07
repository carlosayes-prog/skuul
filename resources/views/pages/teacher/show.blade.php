@extends('layouts.app', ['breadcrumbs' => [
     ['href'=> route('dashboard'), 'text'=> 'Dashboard'],
    ['href'=> route('teachers.index'), 'text'=> 'Teachers'],
    ['href'=> route('teachers.show', $teacher->id), 'text'=> "View $teacher->name's profile", 'active'],
]])

@section('title', __(':name\'s profile', ['name' => $teacher->name]))

@section('page_heading', __(':name\'s profile', ['name' => $teacher->name]) )

@section('content')
    @livewire('show-teacher-profile', ['teacher' => $teacher])
@endsection
