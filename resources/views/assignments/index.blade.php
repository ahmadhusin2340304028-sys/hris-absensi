@extends('layouts.app')

@section('title', 'Penugasan shift')

@section('page')
<x-page-header title="Penugasan shift" subtitle="Shift dan jadwal kerja per departemen atau per karyawan.">
    <a href="{{ route('assignments.create') }}" class="btn btn-primary"><i class="bi bi-plus-lg me-1" aria-hidden="true"></i>Tambah penugasan</a>
</x-page-header>

<div class="card">
    <div class="card-body border-bottom">
        <form method="GET" action="{{ route('assignments.index') }}" data-live-table="#assignmentTable" class="row g-2" role="search">
            <div class="col-lg-4">
                <label for="q" class="visually-hidden">Cari target</label>
                <input type="search" id="q" name="q" value="{{ request('q') }}" class="form-control" placeholder="Cari nama karyawan atau departemen" autocomplete="off">
            </div>
            <div class="col-sm-6 col-lg-3">
                <label for="department_id" class="visually-hidden">Departemen</label>
                <select id="department_id" name="department_id" class="form-select">
                    <option value="">Semua departemen</option>
                    @foreach ($departments as $id => $name)
                        <option value="{{ $id }}" @selected((string) request('department_id') === (string) $id)>{{ $name }}</option>
                    @endforeach
                </select>
            </div>
            <div class="col-sm-6 col-lg-3">
                <label for="status" class="visually-hidden">Status</label>
                <select id="status" name="status" class="form-select">
                    <option value="">Semua status</option>
                    <option value="berjalan" @selected(request('status') === 'berjalan')>Berjalan</option>
                    <option value="mendatang" @selected(request('status') === 'mendatang')>Mendatang</option>
                    <option value="berakhir" @selected(request('status') === 'berakhir')>Berakhir</option>
                </select>
            </div>
        </form>
    </div>
    <div id="assignmentTable" data-live-region>@include('assignments._table')</div>
</div>
@endsection
