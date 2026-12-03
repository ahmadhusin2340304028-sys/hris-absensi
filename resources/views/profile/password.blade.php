@extends('layouts.app')

@section('title', 'Ubah kata sandi')

@section('page')
<x-page-header title="Ubah kata sandi" subtitle="Setelah diganti, sesi Anda di perangkat lain otomatis ditutup." />

<div class="row">
    <div class="col-lg-6">
        <form method="POST" action="{{ route('password.update') }}">
            @csrf
            @method('PUT')
            <div class="card">
                <div class="card-body">
                    <x-form.input name="current_password" type="password" label="Kata sandi saat ini" :required="true" autocomplete="current-password" />
                    <x-form.input name="password" type="password" label="Kata sandi baru" :required="true" minlength="8" autocomplete="new-password"
                        help="Minimal 8 karakter, mengandung huruf dan angka." />
                    <x-form.input name="password_confirmation" type="password" label="Ulangi kata sandi baru" :required="true" minlength="8" autocomplete="new-password" />

                    <div class="d-flex gap-2">
                        <button type="submit" class="btn btn-primary">Simpan kata sandi</button>
                        <a href="{{ route('dashboard') }}" class="btn btn-outline-secondary">Batal</a>
                    </div>
                </div>
            </div>
        </form>
    </div>
</div>
@endsection
