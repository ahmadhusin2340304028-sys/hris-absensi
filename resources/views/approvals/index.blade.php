@extends('layouts.app')

@section('title', 'Persetujuan')

@section('page')
<x-page-header title="Persetujuan" subtitle="Pengajuan cuti, izin, dan sakit yang menunggu keputusan Anda." />

<div class="card">
    <div class="card-body border-bottom">
        <form method="GET" action="{{ route('approvals.index') }}" data-live-table="#approvalTable" class="row g-2" role="search">
            <div class="col-sm-6 col-lg-3">
                <label for="status" class="visually-hidden">Status</label>
                <select id="status" name="status" class="form-select">
                    <option value="all" @selected($status === 'all')>Semua status</option>
                    @foreach ($statuses as $value => $label)
                        <option value="{{ $value }}" @selected($status === $value)>{{ $label }}</option>
                    @endforeach
                </select>
            </div>
            <div class="col-sm-6 col-lg-2">
                <label for="type" class="visually-hidden">Jenis</label>
                <select id="type" name="type" class="form-select">
                    <option value="">Semua jenis</option>
                    @foreach ($types as $value => $label)
                        <option value="{{ $value }}" @selected(request('type') === $value)>{{ $label }}</option>
                    @endforeach
                </select>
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
            <div class="col-sm-6 col-lg-4">
                <label for="q" class="visually-hidden">Cari pemohon</label>
                <input type="search" id="q" name="q" value="{{ request('q') }}" class="form-control" placeholder="Cari nama pemohon" autocomplete="off">
            </div>
        </form>
    </div>
    <div id="approvalTable" data-live-region>@include('approvals._table')</div>
</div>

@include('approvals._reject_modal')
@endsection
