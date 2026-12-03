@extends('layouts.app')

@section('title', 'Karyawan')

@section('page')
<x-page-header title="Karyawan" subtitle="Data pegawai beserta akun loginnya.">
    <a href="{{ route('employees.create') }}" class="btn btn-primary">
        <i class="bi bi-plus-lg me-1" aria-hidden="true"></i>Tambah karyawan
    </a>
</x-page-header>

<div class="card">
    <div class="card-body border-bottom">
        <form method="GET" action="{{ route('employees.index') }}" data-live-table="#employeeTable" class="row g-2" role="search">
            <div class="col-lg-4">
                <label for="q" class="visually-hidden">Cari karyawan</label>
                <input type="search" id="q" name="q" value="{{ request('q') }}" class="form-control" placeholder="Cari nama, email, atau nomor pegawai" autocomplete="off">
            </div>
            <div class="col-sm-4 col-lg-3">
                <label for="department_id" class="visually-hidden">Departemen</label>
                <select id="department_id" name="department_id" class="form-select">
                    <option value="">Semua departemen</option>
                    @foreach ($departments as $id => $name)
                        <option value="{{ $id }}" @selected((string) request('department_id') === (string) $id)>{{ $name }}</option>
                    @endforeach
                </select>
            </div>
            <div class="col-sm-4 col-lg-3">
                <label for="status" class="visually-hidden">Status kepegawaian</label>
                <select id="status" name="status" class="form-select">
                    <option value="">Semua status</option>
                    @foreach ($statuses as $value => $label)
                        <option value="{{ $value }}" @selected(request('status') === $value)>{{ $label }}</option>
                    @endforeach
                </select>
            </div>
            <div class="col-sm-4 col-lg-2">
                <label for="account" class="visually-hidden">Status akun</label>
                <select id="account" name="account" class="form-select">
                    <option value="">Semua akun</option>
                    <option value="aktif" @selected(request('account') === 'aktif')>Akun aktif</option>
                    <option value="nonaktif" @selected(request('account') === 'nonaktif')>Akun nonaktif</option>
                </select>
            </div>
        </form>
    </div>

    <div id="employeeTable" data-live-region>
        @include('employees._table')
    </div>
</div>
@endsection
