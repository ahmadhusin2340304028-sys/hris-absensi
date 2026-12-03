@extends('layouts.app')

@section('title', 'Departemen')

@section('page')
<x-page-header title="Departemen" subtitle="Kelompok kerja tempat karyawan ditugaskan.">
    <button type="button" class="btn btn-primary" data-create-modal="#departmentModal">
        <i class="bi bi-plus-lg me-1" aria-hidden="true"></i>Tambah departemen
    </button>
</x-page-header>

<div class="card">
    <div class="card-body border-bottom">
        <form method="GET" action="{{ route('departments.index') }}" data-live-table="#departmentTable" class="row g-2" role="search">
            <div class="col-md-6 col-lg-5">
                <label for="q" class="visually-hidden">Cari departemen</label>
                <input type="search" id="q" name="q" value="{{ request('q') }}" class="form-control" placeholder="Cari nama atau kode" autocomplete="off">
            </div>
            <div class="col-md-4 col-lg-3">
                <label for="filter" class="visually-hidden">Filter karyawan</label>
                <select id="filter" name="filter" class="form-select">
                    <option value="">Semua departemen</option>
                    <option value="berisi" @selected(request('filter') === 'berisi')>Sudah ada karyawan</option>
                    <option value="kosong" @selected(request('filter') === 'kosong')>Belum ada karyawan</option>
                </select>
            </div>
        </form>
    </div>

    <div id="departmentTable" data-live-region>
        @include('departments._table')
    </div>
</div>

<x-modal id="departmentModal" title="Tambah departemen" data-title-create="Tambah departemen" data-title-edit="Ubah departemen">
    <form method="POST" action="{{ route('departments.store') }}" data-ajax data-refresh="#departmentTable">
        @csrf
        <div class="modal-body">
            <x-form.input name="name" label="Nama departemen" :required="true" maxlength="100" />
            <x-form.input name="code" label="Kode" :required="true" maxlength="20" help="Huruf, angka, strip, atau garis bawah. Contoh: HR-01" />
            <x-form.textarea name="description" label="Deskripsi" maxlength="500" />
        </div>
        <div class="modal-footer">
            <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Batal</button>
            <button type="submit" class="btn btn-primary">Simpan</button>
        </div>
    </form>
</x-modal>
@endsection
