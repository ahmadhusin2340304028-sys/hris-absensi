@extends('layouts.app')

@section('title', 'Shift')

@section('page')
<x-page-header title="Shift" subtitle="Jam masuk, jam pulang, dan aturan keterlambatan serta lembur.">
    <button type="button" class="btn btn-primary" data-create-modal="#shiftModal"><i class="bi bi-plus-lg me-1" aria-hidden="true"></i>Tambah shift</button>
</x-page-header>

<div class="card">
    <div class="card-body border-bottom">
        <form method="GET" action="{{ route('shifts.index') }}" data-live-table="#shiftTable" class="row g-2" role="search">
            <div class="col-md-6 col-lg-5">
                <label for="q" class="visually-hidden">Cari shift</label>
                <input type="search" id="q" name="q" value="{{ request('q') }}" class="form-control" placeholder="Cari nama shift" autocomplete="off">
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
    <div id="shiftTable" data-live-region>@include('shifts._table')</div>
</div>

<x-modal id="shiftModal" title="Tambah shift" data-title-create="Tambah shift" data-title-edit="Ubah shift">
    <form method="POST" action="{{ route('shifts.store') }}" data-ajax data-refresh="#shiftTable">
        @csrf
        <div class="modal-body">
            <x-form.input name="name" label="Nama shift" :required="true" maxlength="100" />
            <div class="row">
                <div class="col-6"><x-form.input name="start_time" type="time" label="Jam masuk" :required="true" value="08:00" /></div>
                <div class="col-6"><x-form.input name="end_time" type="time" label="Jam pulang" :required="true" value="17:00"
                    help="Jam pulang lebih kecil dari jam masuk (mis. 22:00 sampai 06:00) dihitung sebagai shift lintas hari." /></div>
            </div>
            <div class="row">
                <div class="col-6"><x-form.input name="late_tolerance_min" type="number" min="0" max="120" label="Toleransi terlambat (menit)" :required="true" value="10" help="Terlambat jika check-in melewati jam masuk + toleransi." /></div>
                <div class="col-6"><x-form.input name="overtime_after_min" type="number" min="0" max="240" label="Lembur setelah (menit)" :required="true" value="30" help="Lembur dihitung jika pulang melewati jam pulang sebanyak ini. 0 = langsung." /></div>
            </div>
            <input type="hidden" name="is_active" value="0">
            <div class="form-check form-switch">
                <input class="form-check-input" type="checkbox" role="switch" id="shift_active" name="is_active" value="1" checked>
                <label class="form-check-label" for="shift_active">Shift aktif (dapat dipilih pada penugasan baru)</label>
            </div>
        </div>
        <div class="modal-footer">
            <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Batal</button>
            <button type="submit" class="btn btn-primary">Simpan</button>
        </div>
    </form>
</x-modal>
@endsection
