@extends('layouts.app')

@section('title', 'Ubah lokasi absensi')

@section('page')
<x-page-header title="Ubah lokasi absensi" :subtitle="$location->name" />

<form method="POST" action="{{ route('locations.update', $location) }}">
    @csrf
    @method('PUT')
    @include('locations._form')
</form>
@endsection
