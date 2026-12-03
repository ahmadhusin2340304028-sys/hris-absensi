@extends('layouts.app')

@section('title', 'Laporan kehadiran')

@section('page')
<x-page-header title="Laporan kehadiran" subtitle="Rekap, keterlambatan, ketidakhadiran, dan lembur. Ekspor ke Excel atau PDF." />

@if ($errors->any())
    <div class="alert alert-danger" role="alert">
        @foreach ($errors->all() as $message)<div>{{ $message }}</div>@endforeach
    </div>
@endif

@php($carry = array_diff_key(request()->query(), ['type' => 1, 'page' => 1, 'status' => 1]))
<ul class="nav nav-pills mb-3">
    @foreach (\App\Enums\ReportType::cases() as $tab)
        <li class="nav-item">
            <a class="nav-link {{ $tab === $type ? 'active' : '' }}" @if ($tab === $type) aria-current="page" @endif
               href="{{ route('reports.index', ['type' => $tab->value] + $carry) }}">{{ $tab->label() }}</a>
        </li>
    @endforeach
</ul>

<div class="card">
    <div class="card-body border-bottom">
        <form method="GET" action="{{ route('reports.index') }}" data-live-table="#reportTable" class="row g-2" role="search">
            <input type="hidden" name="type" value="{{ $type->value }}">
            <div class="col-6 col-lg-2">
                <label for="from" class="visually-hidden">Dari tanggal</label>
                <input type="date" id="from" name="from" value="{{ $filters->from->toDateString() }}" class="form-control">
            </div>
            <div class="col-6 col-lg-2">
                <label for="to" class="visually-hidden">Sampai tanggal</label>
                <input type="date" id="to" name="to" value="{{ $filters->to->toDateString() }}" class="form-control">
            </div>
            <div class="col-sm-6 col-lg-3">
                <label for="department_id" class="visually-hidden">Departemen</label>
                <select id="department_id" name="department_id" class="form-select">
                    <option value="">Semua departemen</option>
                    @foreach ($departments as $id => $name)
                        <option value="{{ $id }}" @selected((string) $filters->departmentId === (string) $id)>{{ $name }}</option>
                    @endforeach
                </select>
            </div>
            <div class="col-sm-6 col-lg-3">
                <label for="employee_id" class="visually-hidden">Karyawan</label>
                <select id="employee_id" name="employee_id" class="form-select">
                    <option value="">Semua karyawan</option>
                    @foreach ($employees as $id => $label)
                        <option value="{{ $id }}" @selected((string) $filters->employeeId === (string) $id)>{{ $label }}</option>
                    @endforeach
                </select>
            </div>
            <div class="col-lg-2">
                <label for="q" class="visually-hidden">Cari</label>
                <input type="search" id="q" name="q" value="{{ $filters->search }}" class="form-control" placeholder="Cari nama" autocomplete="off">
            </div>
            @if ($type === \App\Enums\ReportType::Absence)
                <div class="col-sm-6 col-lg-3">
                    <label for="status" class="visually-hidden">Jenis</label>
                    <select id="status" name="status" class="form-select">
                        <option value="">Semua jenis</option>
                        @foreach ($absenceStatuses as $value => $label)
                            <option value="{{ $value }}" @selected($filters->status === $value)>{{ $label }}</option>
                        @endforeach
                    </select>
                </div>
            @endif
        </form>
    </div>

    <div id="reportTable" data-live-region>@include('reports._results')</div>
</div>
@endsection
