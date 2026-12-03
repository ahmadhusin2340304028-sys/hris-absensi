@extends('layouts.app')

@section('title', 'Ubah karyawan')

@section('page')
<x-page-header title="Ubah karyawan" :subtitle="$employee->user?->name.' · '.$employee->employee_number" />

<form method="POST" action="{{ route('employees.update', $employee) }}" enctype="multipart/form-data">
    @csrf
    @method('PUT')
    @include('employees._form')
</form>
@endsection
