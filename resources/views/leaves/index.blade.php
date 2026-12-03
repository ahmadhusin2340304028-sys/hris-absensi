@extends('layouts.app')

@section('title', 'Cuti dan izin')

@section('page')
<x-page-header title="Cuti dan izin" :subtitle="'Pengajuan Anda tahun '.$year">
    @if ($employee)
        <a href="{{ route('leaves.create') }}" class="btn btn-primary"><i class="bi bi-plus-lg me-1" aria-hidden="true"></i>Ajukan</a>
    @endif
</x-page-header>

@if (! $employee)
    <div class="alert alert-warning" role="alert">Profil karyawan untuk akun ini belum dibuat. Hubungi HRD.</div>
@else
    <div class="row g-3 mb-4">
        <div class="col-6 col-xl-3"><x-stat-card label="Sisa cuti" :value="$usage['remaining']" icon="bi-calendar2-heart" :hint="'dari '.$usage['quota'].' hari'" /></div>
        <div class="col-6 col-xl-3"><x-stat-card label="Cuti terpakai" :value="$usage['used']" icon="bi-check2-circle" tone="blue" :hint="$usage['pending'].' hari menunggu'" /></div>
        <div class="col-6 col-xl-3"><x-stat-card label="Izin disetujui" :value="(int) ($approvedDays['permission'] ?? 0)" icon="bi-door-open" tone="grey" hint="hari kerja" /></div>
        <div class="col-6 col-xl-3"><x-stat-card label="Sakit disetujui" :value="(int) ($approvedDays['sick'] ?? 0)" icon="bi-bandaid" tone="amber" hint="hari kerja" /></div>
    </div>

    <div class="card">
        <div class="card-body border-bottom">
            <form method="GET" action="{{ route('leaves.index') }}" data-live-table="#leaveTable" class="row g-2">
                <div class="col-sm-4 col-lg-2">
                    <label for="year" class="visually-hidden">Tahun</label>
                    <select id="year" name="year" class="form-select">
                        @foreach ($years as $option)
                            <option value="{{ $option }}" @selected($option === $year)>{{ $option }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="col-sm-4 col-lg-3">
                    <label for="type" class="visually-hidden">Jenis</label>
                    <select id="type" name="type" class="form-select">
                        <option value="">Semua jenis</option>
                        @foreach ($types as $value => $label)
                            <option value="{{ $value }}" @selected(request('type') === $value)>{{ $label }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="col-sm-4 col-lg-3">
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
        <div id="leaveTable" data-live-region>@include('leaves._table')</div>
    </div>
@endif
@endsection
