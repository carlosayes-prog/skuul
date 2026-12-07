@extends('layouts.app', ['breadcrumbs' => [
     ['href'=> route('dashboard'), 'text'=> 'Dashboard'],
    ['href'=> route('parents.index'), 'text'=> 'Parents'],
    ['href'=> route('parents.show', $parent->id), 'text'=> "View $parent->name's profile", 'active'],
]])

@section('title', __(':name\'s profile', ['name' => $parent->name]))

@section('page_heading', __(':name\'s profile', ['name' => $parent->name]) )

@section('content')
    @livewire('show-parent-profile', ['parent' => $parent])
@endsection
