@extends('layouts.app')

@section('title', 'Jabatan')

@section('page')
<x-page-header title="Jabatan" subtitle="Daftar jabatan yang dapat dipilih pada data karyawan.">
    <button type="button" class="btn btn-primary" data-create-modal="#positionModal">
        <i class="bi bi-plus-lg me-1" aria-hidden="true"></i>Tambah jabatan
    </button>
</x-page-header>

<div class="card">
    <div class="card-body border-bottom">
        <form method="GET" action="{{ route('positions.index') }}" data-live-table="#positionTable" class="row g-2" role="search">
            <div class="col-md-6 col-lg-5">
                <label for="q" class="visually-hidden">Cari jabatan</label>
                <input type="search" id="q" name="q" value="{{ request('q') }}" class="form-control" placeholder="Cari nama jabatan" autocomplete="off">
            </div>
        </form>
    </div>

    <div id="positionTable" data-live-region>
        @include('positions._table')
    </div>
</div>

<x-modal id="positionModal" title="Tambah jabatan" data-title-create="Tambah jabatan" data-title-edit="Ubah jabatan">
    <form method="POST" action="{{ route('positions.store') }}" data-ajax data-refresh="#positionTable">
        @csrf
        <div class="modal-body">
            <x-form.input name="name" label="Nama jabatan" :required="true" maxlength="100" />
            <x-form.textarea name="description" label="Deskripsi" maxlength="500" />
        </div>
        <div class="modal-footer">
            <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Batal</button>
            <button type="submit" class="btn btn-primary">Simpan</button>
        </div>
    </form>
</x-modal>
@endsection
