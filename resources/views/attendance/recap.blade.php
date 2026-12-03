@extends('layouts.app')

@section('title', 'Rekap kehadiran')

@section('page')
@php
    $isDaily = $mode === 'harian';
    $presets = [
        'Hari ini' => ['mode' => 'harian', 'date' => today()->toDateString()],
        'Minggu ini' => ['mode' => 'ringkasan', 'from' => today()->startOfWeek()->toDateString(), 'to' => today()->endOfWeek()->toDateString()],
        'Bulan ini' => ['mode' => 'ringkasan', 'from' => today()->startOfMonth()->toDateString(), 'to' => today()->toDateString()],
        'Bulan lalu' => ['mode' => 'ringkasan', 'from' => today()->subMonthNoOverflow()->startOfMonth()->toDateString(), 'to' => today()->subMonthNoOverflow()->endOfMonth()->toDateString()],
    ];
@endphp

<x-page-header title="Rekap kehadiran" :subtitle="$isDaily ? $date->translatedFormat('l, d F Y') : $from->translatedFormat('d M Y').' - '.$to->translatedFormat('d M Y')" />

<div class="d-flex flex-wrap gap-2 mb-3">
    <ul class="nav nav-pills">
        <li class="nav-item"><a class="nav-link {{ $isDaily ? 'active' : '' }}" href="{{ route('attendance.recap', ['mode' => 'harian']) }}">Harian</a></li>
        <li class="nav-item"><a class="nav-link {{ $isDaily ? '' : 'active' }}" href="{{ route('attendance.recap', ['mode' => 'ringkasan']) }}">Ringkasan periode</a></li>
    </ul>
    <div class="d-flex flex-wrap gap-1 ms-lg-auto">
        @foreach ($presets as $label => $query)
            <a href="{{ route('attendance.recap', $query) }}" class="btn btn-sm btn-outline-secondary">{{ $label }}</a>
        @endforeach
    </div>
</div>

<div class="card">
    <div class="card-body border-bottom">
        <form method="GET" action="{{ route('attendance.recap') }}" data-live-table="#recapTable" class="row g-2" role="search">
            <input type="hidden" name="mode" value="{{ $mode }}">
            @if ($isDaily)
                <div class="col-sm-6 col-lg-2">
                    <label for="date" class="visually-hidden">Tanggal</label>
                    <input type="date" id="date" name="date" value="{{ $date->toDateString() }}" class="form-control">
                </div>
            @else
                <div class="col-sm-6 col-lg-2">
                    <label for="from" class="visually-hidden">Dari tanggal</label>
                    <input type="date" id="from" name="from" value="{{ $from->toDateString() }}" class="form-control">
                </div>
                <div class="col-sm-6 col-lg-2">
                    <label for="to" class="visually-hidden">Sampai tanggal</label>
                    <input type="date" id="to" name="to" value="{{ $to->toDateString() }}" class="form-control">
                </div>
            @endif
            <div class="col-lg-3">
                <label for="q" class="visually-hidden">Cari karyawan</label>
                <input type="search" id="q" name="q" value="{{ request('q') }}" class="form-control" placeholder="Cari nama atau nomor pegawai" autocomplete="off">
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
            @if ($isDaily)
                <div class="col-sm-6 col-lg-2">
                    <label for="status" class="visually-hidden">Status</label>
                    <select id="status" name="status" class="form-select">
                        <option value="">Semua status</option>
                        <option value="none" @selected(request('status') === 'none')>Belum ada catatan</option>
                        @foreach ($statuses as $value => $label)
                            <option value="{{ $value }}" @selected(request('status') === $value)>{{ $label }}</option>
                        @endforeach
                    </select>
                </div>
            @endif
        </form>
    </div>

    <div id="recapTable" data-live-region>
        @if ($isDaily)
            @include('attendance._recap_daily')
        @else
            @include('attendance._recap_summary')
        @endif

        <div class="card-footer bg-white d-flex flex-wrap align-items-center justify-content-between gap-2">
            <span class="small text-muted-ink">{{ $rows->total() }} karyawan</span>
            @if ($rows->hasPages())
                {{ $rows->links('pagination::bootstrap-5') }}
            @endif
        </div>
    </div>
</div>
@endsection
