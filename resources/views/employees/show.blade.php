@extends('layouts.app')

@section('title', $employee->user?->name ?? 'Karyawan')

@php
    $name = $employee->user?->name ?? '-';
    $photoUrl = $employee->photo_path ? route('employees.photo', $employee).'?v='.$employee->updated_at->timestamp : null;
    $dash = fn ($value) => filled($value) ? $value : '-';
@endphp

@section('page')
<div class="card mb-3">
    <div class="card-body d-flex flex-wrap align-items-center gap-3">
        <x-avatar :name="$name" :src="$photoUrl" :size="80" />
        <div class="flex-grow-1">
            <h1 class="h4 mb-1">{{ $name }}</h1>
            <div class="text-muted-ink">{{ $employee->position?->name ?? '-' }} &middot; {{ $employee->department?->name ?? '-' }}</div>
            <div class="mt-2 d-flex flex-wrap gap-2">
                <code>{{ $employee->employee_number }}</code>
                <span class="badge text-bg-light border">{{ $employee->user?->role?->label() }}</span>
                <span class="badge text-bg-light border">{{ $employee->employment_status->label() }}</span>
                @if ($employee->user?->is_active)
                    <span class="badge rounded-pill bg-success-subtle text-success-emphasis">Akun aktif</span>
                @else
                    <span class="badge rounded-pill bg-secondary-subtle text-secondary-emphasis">Akun nonaktif</span>
                @endif
            </div>
        </div>
        <div class="d-flex gap-2">
            @can('update', $employee)
                <a href="{{ route('employees.edit', $employee) }}" class="btn btn-primary"><i class="bi bi-pencil me-1" aria-hidden="true"></i>Ubah</a>
            @endcan
            @can('delete', $employee)
                <form method="POST" action="{{ route('employees.destroy', $employee) }}"
                    data-ajax data-redirect="{{ route('employees.index') }}"
                    data-confirm="Hapus karyawan {{ $name }}? Akun login ikut dinonaktifkan, riwayat absensi tetap tersimpan." data-confirm-label="Hapus">
                    @csrf
                    @method('DELETE')
                    <button type="submit" class="btn btn-outline-danger"><i class="bi bi-trash me-1" aria-hidden="true"></i>Hapus</button>
                </form>
            @endcan
        </div>
    </div>
</div>

<div class="row g-3">
    <div class="col-lg-5">
        <div class="card mb-3">
            <div class="card-body">
                <h2 class="h6 mb-3">Kontak dan data pribadi</h2>
                <dl class="row mb-0">
                    <dt class="col-sm-5 fw-medium">Email</dt><dd class="col-sm-7">{{ $employee->user?->email }}</dd>
                    @if ($canSeePersonal)
                        <dt class="col-sm-5 fw-medium">Telepon</dt><dd class="col-sm-7">{{ $dash($employee->phone) }}</dd>
                        <dt class="col-sm-5 fw-medium">NIK</dt><dd class="col-sm-7">{{ $dash($employee->id_number) }}</dd>
                        <dt class="col-sm-5 fw-medium">Tanggal lahir</dt><dd class="col-sm-7">{{ $employee->birth_date?->translatedFormat('d F Y') ?? '-' }}</dd>
                        <dt class="col-sm-5 fw-medium">Jenis kelamin</dt><dd class="col-sm-7">{{ ['L' => 'Laki-laki', 'P' => 'Perempuan'][$employee->gender] ?? '-' }}</dd>
                        <dt class="col-sm-5 fw-medium">Alamat</dt><dd class="col-sm-7 mb-0">{{ $dash($employee->address) }}</dd>
                    @else
                        <dt class="col-sm-5 fw-medium">Telepon</dt><dd class="col-sm-7 mb-0">{{ $dash($employee->phone) }}</dd>
                    @endif
                </dl>
            </div>
        </div>

        <div class="card mb-3">
            <div class="card-body">
                <h2 class="h6 mb-3">Kepegawaian</h2>
                <dl class="row mb-0">
                    <dt class="col-sm-5 fw-medium">Mulai bekerja</dt><dd class="col-sm-7">{{ $employee->join_date->translatedFormat('d F Y') }}</dd>
                    <dt class="col-sm-5 fw-medium">Berakhir</dt><dd class="col-sm-7">{{ $employee->end_date?->translatedFormat('d F Y') ?? '-' }}</dd>
                    <dt class="col-sm-5 fw-medium">Atasan</dt><dd class="col-sm-7">{{ $employee->supervisor?->user?->name ?? '-' }}</dd>
                    <dt class="col-sm-5 fw-medium">Kuota cuti</dt><dd class="col-sm-7 mb-0">{{ $employee->leave_quota }} hari per tahun</dd>
                </dl>
            </div>
        </div>

        <div class="card">
            <div class="card-body">
                <h2 class="h6 mb-3">Lokasi absensi</h2>
                @forelse ($employee->locations as $location)
                    <div class="d-flex justify-content-between"><span>{{ $location->name }}</span><span class="text-muted-ink small">{{ $location->radius_m }} m</span></div>
                @empty
                    <p class="text-muted-ink mb-0">Belum ada lokasi yang ditetapkan.</p>
                @endforelse
            </div>
        </div>
    </div>

    <div class="col-lg-7">
        @if ($employee->subordinates->isNotEmpty())
            <div class="card mb-3">
                <div class="card-body pb-2"><h2 class="h6 mb-0">Anggota tim ({{ $employee->subordinates->count() }})</h2></div>
                <ul class="list-group list-group-flush">
                    @foreach ($employee->subordinates as $member)
                        <li class="list-group-item d-flex justify-content-between">
                            <span>{{ $member->user?->name ?? '-' }}</span>
                            <span class="text-muted-ink small">{{ $member->employee_number }}</span>
                        </li>
                    @endforeach
                </ul>
            </div>
        @endif

        <div class="card">
            <div class="card-body pb-2"><h2 class="h6 mb-0">Kehadiran terakhir</h2></div>
            @if ($recent->isEmpty())
                <x-empty-state title="Belum ada catatan kehadiran" icon="bi-clock-history" />
            @else
                <div class="table-responsive">
                    <table class="table mb-0">
                        <thead><tr><th scope="col">Tanggal</th><th scope="col">Masuk</th><th scope="col">Pulang</th><th scope="col">Status</th></tr></thead>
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
    </div>
</div>
@endsection
