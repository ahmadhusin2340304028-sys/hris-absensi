@extends('layouts.app')

@section('title', 'Hari libur')

@section('page')
<x-page-header title="Hari libur" subtitle="Pada tanggal ini karyawan tidak wajib absen dan tidak dicatat alpha.">
    <button type="button" class="btn btn-primary" data-create-modal="#holidayModal"><i class="bi bi-plus-lg me-1" aria-hidden="true"></i>Tambah hari libur</button>
</x-page-header>

<div class="card">
    <div class="card-body border-bottom">
        <form method="GET" action="{{ route('holidays.index') }}" data-live-table="#holidayTable" class="row g-2" role="search">
            <div class="col-sm-4 col-lg-2">
                <label for="year" class="visually-hidden">Tahun</label>
                <select id="year" name="year" class="form-select">
                    @foreach ($years as $option)
                        <option value="{{ $option }}" @selected($option === $year)>{{ $option }}</option>
                    @endforeach
                </select>
            </div>
            <div class="col-sm-8 col-lg-4">
                <label for="q" class="visually-hidden">Cari hari libur</label>
                <input type="search" id="q" name="q" value="{{ request('q') }}" class="form-control" placeholder="Cari nama hari libur" autocomplete="off">
            </div>
        </form>
    </div>
    <div id="holidayTable" data-live-region>@include('holidays._table')</div>
</div>

<x-modal id="holidayModal" title="Tambah hari libur" data-title-create="Tambah hari libur" data-title-edit="Ubah hari libur">
    <form method="POST" action="{{ route('holidays.store') }}" data-ajax data-refresh="#holidayTable">
        @csrf
        <div class="modal-body">
            <x-form.input name="holiday_date" type="date" label="Tanggal" :required="true" />
            <x-form.input name="name" label="Nama hari libur" :required="true" maxlength="100" />
        </div>
        <div class="modal-footer">
            <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Batal</button>
            <button type="submit" class="btn btn-primary">Simpan</button>
        </div>
    </form>
</x-modal>
@endsection
