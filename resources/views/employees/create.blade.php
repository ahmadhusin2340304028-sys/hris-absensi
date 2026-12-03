@extends('layouts.app')

@section('title', 'Tambah karyawan')

@section('page')
<x-page-header title="Tambah karyawan" subtitle="Akun login dibuat otomatis bersama data karyawan." />

<form method="POST" action="{{ route('employees.store') }}" enctype="multipart/form-data">
    @csrf
    @include('employees._form')
</form>
@endsection
