@extends('layouts.app')

@section('title', 'Tambah lokasi absensi')

@section('page')
<x-page-header title="Tambah lokasi absensi" subtitle="Klik peta untuk menentukan titik, lalu atur radiusnya." />

<form method="POST" action="{{ route('locations.store') }}">
    @csrf
    @include('locations._form', ['location' => null])
</form>
@endsection
