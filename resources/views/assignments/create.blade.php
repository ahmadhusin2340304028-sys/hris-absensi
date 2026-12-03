@extends('layouts.app')

@section('title', 'Tambah penugasan shift')

@section('page')
<x-page-header title="Tambah penugasan shift" subtitle="Tentukan siapa yang bekerja dengan shift dan jadwal apa, dan mulai kapan." />

<form method="POST" action="{{ route('assignments.store') }}">
    @csrf
    @include('assignments._form')
</form>
@endsection
