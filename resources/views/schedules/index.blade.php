@extends('layouts.app')

@section('title', 'Jadwal kerja')

@section('page')
<x-page-header title="Jadwal kerja" subtitle="Hari kerja dalam seminggu. Hari libur nasional diatur terpisah.">
    <button type="button" class="btn btn-primary" data-create-modal="#scheduleModal"><i class="bi bi-plus-lg me-1" aria-hidden="true"></i>Tambah jadwal</button>
</x-page-header>

<div class="card">
    <div class="card-body border-bottom">
        <form method="GET" action="{{ route('schedules.index') }}" data-live-table="#scheduleTable" class="row g-2" role="search">
            <div class="col-md-6 col-lg-5">
                <label for="q" class="visually-hidden">Cari jadwal</label>
                <input type="search" id="q" name="q" value="{{ request('q') }}" class="form-control" placeholder="Cari nama jadwal" autocomplete="off">
            </div>
        </form>
    </div>
    <div id="scheduleTable" data-live-region>@include('schedules._table')</div>
</div>

<x-modal id="scheduleModal" title="Tambah jadwal kerja" data-title-create="Tambah jadwal kerja" data-title-edit="Ubah jadwal kerja">
    <form method="POST" action="{{ route('schedules.store') }}" data-ajax data-refresh="#scheduleTable">
        @csrf
        <div class="modal-body">
            <x-form.input name="name" label="Nama jadwal" :required="true" maxlength="100" />
            <fieldset class="mb-1" data-error-group>
                <legend class="form-label fs-6">Hari kerja <span class="text-danger" aria-hidden="true">*</span></legend>
                @foreach ([1 => 'Senin', 2 => 'Selasa', 3 => 'Rabu', 4 => 'Kamis', 5 => 'Jumat', 6 => 'Sabtu', 7 => 'Minggu'] as $number => $label)
                    <div class="form-check form-check-inline">
                        <input class="form-check-input" type="checkbox" name="work_days[]" id="day{{ $number }}" value="{{ $number }}" @checked($number <= 5)>
                        <label class="form-check-label" for="day{{ $number }}">{{ $label }}</label>
                    </div>
                @endforeach
            </fieldset>
        </div>
        <div class="modal-footer">
            <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Batal</button>
            <button type="submit" class="btn btn-primary">Simpan</button>
        </div>
    </form>
</x-modal>
@endsection
