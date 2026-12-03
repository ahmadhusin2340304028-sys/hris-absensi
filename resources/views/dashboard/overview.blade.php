@extends('layouts.app')

@section('title', 'Dashboard')

@php
    $isManager = $user->hasRole(\App\Enums\Role::Manager);
    $isHr = $user->hasRole(\App\Enums\Role::Admin, \App\Enums\Role::Hrd);
    $link = fn (string $name) => \Illuminate\Support\Facades\Route::has($name) ? route($name) : null;
@endphp

@section('page')
<x-page-header
    :title="'Halo, '.$user->name"
    :subtitle="$overview['date']->translatedFormat('l, d F Y').' · '.($isManager ? 'Ringkasan tim Anda' : 'Ringkasan seluruh karyawan')" />

@unless ($overview['working'])
    <div class="alert alert-secondary d-flex align-items-center gap-2" role="status">
        <i class="bi bi-calendar-x" aria-hidden="true"></i>
        <span>{{ $overview['day_note'] }} Tidak ada kewajiban absen hari ini.</span>
    </div>
@endunless

<div class="row g-3 mb-4">
    <div class="col-sm-6 col-xl-4">
        <x-stat-card label="{{ $isManager ? 'Anggota tim' : 'Total karyawan' }}" :value="$overview['total']" icon="bi-people" hint="Karyawan aktif" :href="$isManager ? null : $link('employees.index')" />
    </div>
    <div class="col-sm-6 col-xl-4">
        <x-stat-card label="Hadir hari ini" :value="$overview['attended']" icon="bi-check2-circle"
            :hint="$overview['working'] ? $overview['rate'].'% dari '.$overview['expected'].' yang dijadwalkan' : null" />
    </div>
    <div class="col-sm-6 col-xl-4">
        <x-stat-card label="Terlambat" :value="$overview['late']" icon="bi-alarm" tone="amber" />
    </div>
    <div class="col-sm-6 col-xl-4">
        <x-stat-card label="Izin dan sakit" :value="$overview['excused']" icon="bi-bandaid" tone="blue"
            :hint="$overview['leave'].' cuti'" />
    </div>
    <div class="col-sm-6 col-xl-4">
        <x-stat-card label="Belum absen" :value="$overview['not_yet']" icon="bi-hourglass-split" tone="grey"
            :hint="$overview['absent'] > 0 ? $overview['absent'].' alpha tercatat' : null" />
    </div>
    <div class="col-sm-6 col-xl-4">
        <x-stat-card label="Menunggu persetujuan" :value="$overview['pending_leaves']" icon="bi-envelope-paper" tone="red"
            hint="Pengajuan cuti, izin, dan sakit" :href="$link('approvals.index')" />
    </div>
</div>

<div class="row g-3 mb-4">
    <div class="col-lg-8">
        <div class="card h-100">
            <div class="card-body">
                <div class="d-flex flex-wrap align-items-center justify-content-between gap-2 mb-3">
                    <h2 class="h6 mb-0">Rekapitulasi kehadiran</h2>
                    <div class="btn-group btn-group-sm" role="group" aria-label="Rentang grafik" id="chartRange">
                        <button type="button" class="btn btn-outline-primary active" data-range="daily" aria-pressed="true">14 hari</button>
                        <button type="button" class="btn btn-outline-primary" data-range="monthly" aria-pressed="false">6 bulan</button>
                    </div>
                </div>
                <div class="position-relative" style="height: 300px">
                    <canvas id="attendanceChart" data-url="{{ route('dashboard.chart') }}" role="img" aria-label="Grafik batang rekapitulasi kehadiran"></canvas>
                    <div id="chartEmpty" class="d-none position-absolute top-50 start-50 translate-middle">
                        <x-empty-state title="Belum ada data kehadiran" text="Grafik muncul setelah ada catatan absensi." icon="bi-bar-chart" />
                    </div>
                </div>
            </div>
        </div>
    </div>

    <div class="col-lg-4">
        <div class="card h-100">
            <div class="card-body pb-2">
                <h2 class="h6 mb-1">Belum absen hari ini</h2>
                <p class="small text-muted-ink mb-0">{{ $overview['working'] ? 'Karyawan aktif tanpa catatan absensi.' : 'Hari ini bukan hari kerja.' }}</p>
            </div>
            @if ($notYet->isEmpty())
                <x-empty-state title="{{ $overview['working'] ? 'Semua sudah tercatat' : 'Tidak ada yang perlu absen' }}" icon="bi-check2-all" />
            @else
                <ul class="list-group list-group-flush">
                    @foreach ($notYet as $employee)
                        <li class="list-group-item">
                            <div class="fw-medium">{{ $employee->user?->name ?? '-' }}</div>
                            <div class="small text-muted-ink">{{ $employee->department?->name ?? '-' }} &middot; {{ $employee->employee_number }}</div>
                        </li>
                    @endforeach
                </ul>
                @if ($overview['not_yet'] > $notYet->count())
                    <div class="card-footer bg-white small text-muted-ink">dan {{ $overview['not_yet'] - $notYet->count() }} lainnya</div>
                @endif
            @endif
        </div>
    </div>
</div>

@if ($isHr)
    <div class="card mb-4">
        <div class="card-body pb-2">
            <h2 class="h6 mb-0">Aktivitas terbaru</h2>
        </div>
        @if ($activities->isEmpty())
            <x-empty-state title="Belum ada aktivitas" icon="bi-activity" />
        @else
            <ul class="list-group list-group-flush">
                @foreach ($activities as $activity)
                    <li class="list-group-item d-flex flex-wrap justify-content-between gap-1">
                        <span><strong class="fw-medium">{{ $activity->user?->name ?? 'Sistem' }}</strong> {{ $activity->sentence }}</span>
                        <span class="small text-muted-ink">{{ $activity->created_at->diffForHumans() }}</span>
                    </li>
                @endforeach
            </ul>
        @endif
    </div>
@endif

@endsection
