@extends('layouts.app')

@section('title', 'Riwayat kehadiran')

@section('page')
@php
    $count = fn (string $status) => (int) ($summary[$status]->total ?? 0);
    $lateMinutes = (int) $summary->sum('late_minutes');
    $workMinutes = (int) $summary->sum('work_minutes');
@endphp

<x-page-header title="Riwayat kehadiran" :subtitle="$month->translatedFormat('F Y')" />

@if (! $employee)
    <div class="alert alert-warning" role="alert">Profil karyawan untuk akun ini belum dibuat.</div>
@else
    <div class="row g-3 mb-4">
        <div class="col-6 col-xl-3"><x-stat-card label="Hadir" :value="$count('present') + $count('late')" icon="bi-check2-circle" :hint="'Total kerja '.intdiv($workMinutes, 60).' jam'" /></div>
        <div class="col-6 col-xl-3"><x-stat-card label="Terlambat" :value="$count('late')" icon="bi-alarm" tone="amber" :hint="$lateMinutes.' menit total'" /></div>
        <div class="col-6 col-xl-3"><x-stat-card label="Izin, sakit, cuti" :value="$count('permission') + $count('sick') + $count('leave')" icon="bi-bandaid" tone="blue" /></div>
        <div class="col-6 col-xl-3"><x-stat-card label="Alpha" :value="$count('absent')" icon="bi-x-circle" tone="red" /></div>
    </div>

    <div class="card">
        <div class="card-body border-bottom">
            <form method="GET" action="{{ route('attendance.history') }}" data-live-table="#historyTable" class="row g-2">
                <div class="col-sm-5 col-lg-3">
                    <label for="month" class="visually-hidden">Bulan</label>
                    <input type="month" id="month" name="month" value="{{ $month->format('Y-m') }}" pattern="\d{4}-\d{2}" class="form-control">
                </div>
                <div class="col-sm-5 col-lg-3">
                    <label for="status" class="visually-hidden">Status</label>
                    <select id="status" name="status" class="form-select">
                        <option value="">Semua status</option>
                        @foreach ($statuses as $value => $label)
                            <option value="{{ $value }}" @selected(request('status') === $value)>{{ $label }}</option>
                        @endforeach
                    </select>
                </div>
            </form>
        </div>

        <div id="historyTable" data-live-region>
            @include('attendance._history_table')
        </div>
    </div>
@endif
@endsection
