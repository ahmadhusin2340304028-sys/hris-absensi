@extends('layouts.app')

@section('title', 'Absensi')

@section('page')
<x-page-header title="Absensi" :subtitle="now()->translatedFormat('l, d F Y')" />

@if (! $employee)
    <div class="alert alert-warning" role="alert">
        Profil karyawan untuk akun ini belum dibuat, sehingga Anda belum dapat absen. Hubungi HRD.
    </div>
@else
    @php
        $state = $ctx['state'];
        $attendance = $ctx['attendance'];
        $shift = $ctx['shift'];
        $interactive = in_array($state, ['ready_in', 'ready_out'], true);
        $tones = ['no_schedule' => 'warning', 'day_off' => 'info', 'leave' => 'info', 'too_early' => 'warning', 'closed' => 'warning', 'recorded' => 'info', 'done' => 'success'];
        $isIn = $state === 'ready_in';
    @endphp

    <div class="row g-3">
        <div class="col-lg-7">
            <div class="card">
                <div class="card-body">
                    @if ($interactive)
                        <div id="attendanceApp"
                            data-locations="{{ json_encode($locations) }}"
                            data-action-url="{{ $isIn ? route('attendance.check-in') : route('attendance.check-out') }}"
                            data-max-accuracy="{{ config('attendance.max_accuracy_m') }}"
                            data-selfie-required="{{ config('attendance.selfie_required') ? 1 : 0 }}">

                            <div class="text-center mb-3">
                                <div class="display-5 fw-medium tnum" id="clock">--:--:--</div>
                                <div class="text-muted-ink">{{ $isIn ? 'Siap melakukan check-in' : 'Siap melakukan check-out' }}</div>
                            </div>

                            <div id="geoStatus" class="alert alert-secondary py-2 mb-3" role="status" aria-live="polite">Mendeteksi lokasi Anda...</div>

                            <div id="attendanceMap" class="rounded border mb-3" style="height: 260px" role="img" aria-label="Peta lokasi absensi dan posisi Anda"></div>

                            <h2 class="h6">Foto selfie</h2>
                            <div class="mb-3">
                                <button type="button" class="btn btn-outline-primary" id="startCamera"><i class="bi bi-camera me-1" aria-hidden="true"></i>Buka kamera</button>

                                <div id="cameraBox" class="d-none">
                                    <video id="cameraVideo" class="w-100 rounded bg-dark" style="max-height: 360px; transform: scaleX(-1)" autoplay playsinline muted></video>
                                    <button type="button" class="btn btn-primary mt-2" id="captureBtn"><i class="bi bi-camera-fill me-1" aria-hidden="true"></i>Ambil foto</button>
                                </div>

                                <div id="previewBox" class="d-none">
                                    <img id="selfiePreview" class="rounded border d-block mb-2" style="max-height: 240px" alt="Pratinjau selfie">
                                    <button type="button" class="btn btn-sm btn-outline-secondary" id="retakeBtn">Foto ulang</button>
                                </div>

                                <div id="fallbackBox" class="d-none mt-2">
                                    <label for="selfieFile" class="form-label small">Atau pilih foto dari perangkat</label>
                                    <input type="file" id="selfieFile" accept="image/*" capture="user" class="form-control">
                                </div>
                                <canvas id="selfieCanvas" class="d-none"></canvas>
                            </div>

                            <div id="formError" class="alert alert-danger d-none" role="alert"></div>

                            <button type="button" class="btn btn-primary btn-lg w-100" id="submitBtn" disabled>
                                {{ $isIn ? 'Check-in sekarang' : 'Check-out sekarang' }}
                            </button>
                            <div class="form-text text-center" id="submitHint" aria-live="polite"></div>
                        </div>
                    @else
                        <div class="alert alert-{{ $tones[$state] ?? 'secondary' }} mb-0" role="status">
                            <i class="bi bi-info-circle me-1" aria-hidden="true"></i>{{ $ctx['message'] }}
                        </div>
                    @endif
                </div>
            </div>
        </div>

        <div class="col-lg-5">
            <div class="card mb-3">
                <div class="card-body">
                    <h2 class="h6 mb-3">Shift hari ini</h2>
                    @if ($shift && $ctx['window'])
                        <dl class="row mb-0">
                            <dt class="col-5 fw-medium">Shift</dt><dd class="col-7">{{ $shift->name }}</dd>
                            <dt class="col-5 fw-medium">Jam kerja</dt><dd class="col-7 tnum">{{ $ctx['window']['start']->format('H:i') }} - {{ $ctx['window']['end']->format('H:i') }}</dd>
                            <dt class="col-5 fw-medium">Toleransi</dt><dd class="col-7 mb-0">{{ $shift->late_tolerance_min }} menit</dd>
                        </dl>
                    @else
                        <p class="text-muted-ink mb-0">Belum ada shift yang ditetapkan.</p>
                    @endif
                </div>
            </div>

            <div class="card">
                <div class="card-body">
                    <h2 class="h6 mb-3">Catatan hari ini</h2>
                    @if ($attendance)
                        <dl class="row mb-0">
                            <dt class="col-5 fw-medium">Status</dt><dd class="col-7"><x-status-badge :status="$attendance->status" /></dd>
                            <dt class="col-5 fw-medium">Masuk</dt>
                            <dd class="col-7 tnum">
                                {{ $attendance->check_in_at?->format('H:i') ?? '-' }}
                                @if ($attendance->late_minutes > 0)<span class="text-warning-emphasis small">(terlambat {{ $attendance->late_minutes }} m)</span>@endif
                                @if ($attendance->check_in_photo)<a href="{{ route('attendance.photo', [$attendance, 'masuk']) }}" target="_blank" rel="noopener" class="ms-1" aria-label="Lihat foto masuk"><i class="bi bi-image" aria-hidden="true"></i></a>@endif
                            </dd>
                            <dt class="col-5 fw-medium">Pulang</dt>
                            <dd class="col-7 tnum">
                                {{ $attendance->check_out_at?->format('H:i') ?? '-' }}
                                @if ($attendance->check_out_photo)<a href="{{ route('attendance.photo', [$attendance, 'pulang']) }}" target="_blank" rel="noopener" class="ms-1" aria-label="Lihat foto pulang"><i class="bi bi-image" aria-hidden="true"></i></a>@endif
                            </dd>
                            <dt class="col-5 fw-medium">Durasi kerja</dt><dd class="col-7"><x-minutes :value="$attendance->work_minutes" /></dd>
                            <dt class="col-5 fw-medium">Lembur</dt><dd class="col-7 mb-0"><x-minutes :value="$attendance->overtime_minutes" /></dd>
                        </dl>
                    @else
                        <p class="text-muted-ink mb-0">Belum ada catatan absensi hari ini.</p>
                    @endif
                </div>
            </div>
        </div>
    </div>
@endif
@endsection
