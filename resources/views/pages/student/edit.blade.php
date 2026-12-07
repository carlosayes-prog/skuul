@extends('layouts.app', ['breadcrumbs' => [
        ['href'=> route('dashboard'), 'text'=> 'Dashboard'],
        ['href'=> route('students.index'), 'text'=> 'Students' , ],
        ['href'=> route('students.edit', $student->id), 'text'=> "Edit $student->name" , 'active']
]])
@section('title',  __('Edit :name', ['name' => $student->name]))

@section('page_heading',  __('Edit :name', ['name' => $student->name]))

@section('content')
    @livewire('edit-student-form', ['student' => $student])
@endsection
