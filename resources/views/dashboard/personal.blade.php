@extends('layouts.app')

@section('title', 'Dashboard')

@section('page')
<x-page-header :title="'Halo, '.$user->name" :subtitle="now()->translatedFormat('l, d F Y').' · Ringkasan kehadiran Anda'">
    @if ($employee)
        <a href="{{ route('attendance.index') }}" class="btn btn-primary"><i class="bi bi-geo-alt me-1" aria-hidden="true"></i>Absen sekarang</a>
    @endif
</x-page-header>

@if (! $employee)
    <div class="alert alert-warning" role="alert">
        Profil karyawan untuk akun ini belum dibuat. Hubungi HRD agar data kehadiran Anda dapat dicatat.
    </div>
@else
    @unless ($working_today)
        <div class="alert alert-secondary d-flex align-items-center gap-2" role="status">
            <i class="bi bi-calendar-x" aria-hidden="true"></i>
            <span>{{ $day_note }} Tidak ada kewajiban absen hari ini.</span>
        </div>
    @endunless

    <div class="row g-3 mb-4">
        <div class="col-sm-6 col-xl-3">
            @php
                $statusText = $today_attendance?->status?->label() ?? ($working_today ? 'Belum absen' : 'Libur');
                $statusHint = $today_attendance?->check_in_at ? 'Masuk '.$today_attendance->check_in_at->format('H:i') : null;
            @endphp
            <x-stat-card label="Status hari ini" :value="$statusText" icon="bi-geo-alt" :hint="$statusHint" />
        </div>
        <div class="col-sm-6 col-xl-3">
            <x-stat-card label="Hadir bulan ini" :value="$month_attended" icon="bi-check2-circle" tone="blue" hint="Hari" />
        </div>
        <div class="col-sm-6 col-xl-3">
            <x-stat-card label="Terlambat bulan ini" :value="$month_late" icon="bi-alarm" tone="amber" hint="Kali" />
        </div>
        <div class="col-sm-6 col-xl-3">
            <x-stat-card label="Sisa cuti" :value="$leave_remaining" icon="bi-calendar2-heart" tone="grey" :hint="'dari '.$leave_quota.' hari tahun ini'" />
        </div>
    </div>

    <div class="card">
        <div class="card-body pb-2">
            <h2 class="h6 mb-0">Kehadiran terakhir</h2>
        </div>
        @if ($recent->isEmpty())
            <x-empty-state title="Belum ada catatan kehadiran" icon="bi-clock-history" />
        @else
            <div class="table-responsive">
                <table class="table mb-0">
                    <thead>
                        <tr>
                            <th scope="col">Tanggal</th>
                            <th scope="col">Masuk</th>
                            <th scope="col">Pulang</th>
                            <th scope="col">Status</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($recent as $attendance)
                            <tr>
                                <td>{{ $attendance->attendance_date->translatedFormat('D, d M Y') }}</td>
                                <td class="tnum">{{ $attendance->check_in_at?->format('H:i') ?? '-' }}</td>
                                <td class="tnum">{{ $attendance->check_out_at?->format('H:i') ?? '-' }}</td>
                                <td><x-status-badge :status="$attendance->status" /></td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        @endif
    </div>
@endif
@endsection
