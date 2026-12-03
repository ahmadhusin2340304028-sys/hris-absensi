@extends('layouts.base')

@section('title', 'Masuk')

@push('styles')
<style>
    .login-shell { min-height: 100vh; }
    .clock-panel {
        background: var(--brand-dark);
        color: #e6f1ee;
        display: flex;
        flex-direction: column;
        justify-content: space-between;
        padding: 2.5rem;
    }
    .clock-time {
        font-size: clamp(3rem, 8vw, 5.5rem);
        font-weight: 500;
        line-height: 1;
        letter-spacing: -0.02em;
        font-variant-numeric: tabular-nums;
    }
    .clock-date { color: #a9c7bf; margin-top: .75rem; font-size: 1.05rem; }
    .login-card { max-width: 400px; width: 100%; }
    .demo-box { border: 1px dashed var(--line); border-radius: .5rem; font-size: .85rem; }
    @media (max-width: 991.98px) {
        .clock-panel { padding: 1.75rem 1.5rem; gap: 1.5rem; }
    }
</style>
@endpush

@section('content')
<div class="container-fluid login-shell">
    <div class="row login-shell">
        <aside class="col-lg-6 clock-panel" aria-label="Waktu saat ini">
            <div class="fw-semibold fs-5">{{ config('app.name') }}</div>
            <div>
                <div class="clock-time" id="clock" aria-live="off">--:--:--</div>
                <div class="clock-date" id="clock-date">&nbsp;</div>
            </div>
            <div class="small" style="color:#a9c7bf">Catat kehadiran dari mana saja, di titik yang sudah ditentukan.</div>
        </aside>

        <main class="col-lg-6 d-flex align-items-center justify-content-center p-4 p-lg-5">
            <div class="login-card">
                <h1 class="h3 fw-semibold mb-1">Masuk ke akun Anda</h1>
                <p class="text-muted-ink mb-4">Gunakan email dan kata sandi dari HRD.</p>

                <form method="POST" action="{{ route('login.store') }}" novalidate>
                    @csrf

                    <div class="mb-3">
                        <label for="email" class="form-label fw-medium">Email</label>
                        <input id="email" type="email" name="email" value="{{ old('email') }}"
                               class="form-control form-control-lg @error('email') is-invalid @enderror"
                               autocomplete="username" required autofocus>
                        @error('email')
                            <div class="invalid-feedback">{{ $message }}</div>
                        @enderror
                    </div>

                    <div class="mb-3">
                        <label for="password" class="form-label fw-medium">Kata sandi</label>
                        <input id="password" type="password" name="password"
                               class="form-control form-control-lg @error('password') is-invalid @enderror"
                               autocomplete="current-password" required>
                        @error('password')
                            <div class="invalid-feedback">{{ $message }}</div>
                        @enderror
                    </div>

                    <div class="form-check mb-4">
                        <input class="form-check-input" type="checkbox" name="remember" id="remember" value="1">
                        <label class="form-check-label" for="remember">Ingat saya di perangkat ini</label>
                    </div>

                    <button type="submit" class="btn btn-primary btn-lg w-100">Masuk</button>
                </form>

                @if (app()->environment('local'))
                    <div class="demo-box p-3 mt-4">
                        <div class="fw-medium mb-1">Akun uji (hanya tampil di lingkungan lokal)</div>
                        <div class="text-muted-ink">
                            admin@hris.test &middot; hrd@hris.test &middot; manager@hris.test &middot; karyawan@hris.test<br>
                            Kata sandi semuanya: <code>password</code>
                        </div>
                    </div>
                @endif
            </div>
        </main>
    </div>
</div>
@endsection

@push('scripts')
<script nonce="{{ \Illuminate\Support\Facades\Vite::cspNonce() }}">
    (function () {
        var time = document.getElementById('clock');
        var date = document.getElementById('clock-date');
        function tick() {
            var now = new Date();
            time.textContent = now.toLocaleTimeString('id-ID', { hour12: false }).replace(/\./g, ':');
            date.textContent = now.toLocaleDateString('id-ID', {
                weekday: 'long', day: 'numeric', month: 'long', year: 'numeric'
            });
        }
        tick();
        setInterval(tick, 1000);
    })();
</script>
@endpush
