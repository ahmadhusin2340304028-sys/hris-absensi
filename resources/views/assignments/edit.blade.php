@extends('layouts.app')

@section('title', 'Ubah penugasan shift')

@section('page')
<x-page-header title="Ubah penugasan shift" :subtitle="$assignment->targetLabel()" />

<form method="POST" action="{{ route('assignments.update', $assignment) }}">
    @csrf
    @method('PUT')
    @include('assignments._form')
</form>
@endsection
