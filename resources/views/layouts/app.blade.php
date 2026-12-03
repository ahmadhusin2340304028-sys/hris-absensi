@extends('layouts.base')

@section('content')
<a class="visually-hidden-focusable position-absolute p-2 bg-white" href="#main">Lewati ke konten utama</a>

<div class="app-shell">
    <x-sidebar />

    <div class="app-main">
        <x-navbar />

        <main class="app-content" id="main">
            @yield('page')
        </main>
    </div>
</div>

<div class="toast-container position-fixed top-0 end-0 p-3" id="toastContainer" style="z-index: 1090"></div>
<div id="flash" hidden data-success="{{ session('success') }}" data-error="{{ session('error') }}"></div>

<div class="modal fade" id="confirmModal" tabindex="-1" aria-labelledby="confirmModalLabel" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered modal-sm">
        <div class="modal-content">
            <div class="modal-body">
                <h2 class="h6" id="confirmModalLabel">Konfirmasi</h2>
                <p class="mb-0 text-muted-ink" data-confirm-message></p>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Batal</button>
                <button type="button" class="btn btn-danger" data-confirm-yes>Ya, lanjutkan</button>
            </div>
        </div>
    </div>
</div>
@endsection
