@extends('layouts.app', ['breadcrumbs' => [
        ['href'=> route('dashboard'), 'text'=> 'Dashboard'],
        ['href'=> route('teachers.index'), 'text'=> 'Teachers' , ],
        ['href'=> route('teachers.edit', $teacher->id), 'text'=> "Edit $teacher->name" , 'active']
]])
@section('title',  __('Edit :name', ['name' => $teacher->name]))

@section('page_heading',  __('Edit :name', ['name' => $teacher->name]))

@section('content')
    @livewire('edit-teacher-form', ['teacher' => $teacher])
@endsection
