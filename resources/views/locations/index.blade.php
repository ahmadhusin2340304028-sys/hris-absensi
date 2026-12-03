@extends('layouts.app')

@section('title', 'Lokasi absensi')

@section('page')
<x-page-header title="Lokasi absensi" subtitle="Titik dan radius tempat karyawan boleh melakukan absen.">
    <a href="{{ route('locations.create') }}" class="btn btn-primary"><i class="bi bi-plus-lg me-1" aria-hidden="true"></i>Tambah lokasi</a>
</x-page-header>

<div class="card">
    <div class="card-body border-bottom">
        <form method="GET" action="{{ route('locations.index') }}" data-live-table="#locationTable" class="row g-2" role="search">
            <div class="col-md-6 col-lg-5">
                <label for="q" class="visually-hidden">Cari lokasi</label>
                <input type="search" id="q" name="q" value="{{ request('q') }}" class="form-control" placeholder="Cari nama atau alamat" autocomplete="off">
            </div>
            <div class="col-md-4 col-lg-3">
                <label for="status" class="visually-hidden">Status</label>
                <select id="status" name="status" class="form-select">
                    <option value="">Semua status</option>
                    <option value="aktif" @selected(request('status') === 'aktif')>Aktif</option>
                    <option value="nonaktif" @selected(request('status') === 'nonaktif')>Nonaktif</option>
                </select>
            </div>
        </form>
    </div>

    <div id="locationTable" data-live-region>
        @include('locations._table')
    </div>
</div>
@endsection
