@extends('layouts.app', ['breadcrumbs' => [
        ['href'=> route('dashboard'), 'text'=> 'Dashboard'],
        ['href'=> route('exams.index'), 'text'=> 'Exams' , ],
        ['href'=> route('exams.edit', $exam->id), 'text'=> "Edit $exam->name" , 'active']
]])
@section('title', __('Edit :name', ['name' => $exam->name]))

@section('page_heading', __('Edit :name', ['name' => $exam->name]))

@section('content')
    @livewire('edit-exam-form', ['exam' => $exam])
@endsection
