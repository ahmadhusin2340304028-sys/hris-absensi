@extends('layouts.app')

@section('title', 'Detail pengajuan')

@section('page')
@php
    $owner = $leave->employee;
    $sameDay = $leave->end_date->eq($leave->start_date);
@endphp

<x-page-header :title="$leave->type->label().' '.$leave->total_days.' hari kerja'"
    :subtitle="$leave->start_date->translatedFormat('d F Y').($sameDay ? '' : ' - '.$leave->end_date->translatedFormat('d F Y'))">
    <a href="{{ auth()->user()->hasRole(\App\Enums\Role::Employee) || $owner?->user_id === auth()->id() ? route('leaves.index') : route('approvals.index') }}" class="btn btn-outline-secondary">Kembali</a>
</x-page-header>

<div class="row g-3">
    <div class="col-lg-8">
        <div class="card mb-3">
            <div class="card-body">
                <div class="d-flex flex-wrap align-items-center gap-2 mb-3">
                    <x-status-badge :status="$leave->status" />
                    <span class="badge text-bg-light border">{{ $leave->type->label() }}</span>
                    <span class="small text-muted-ink">Diajukan {{ $leave->created_at->translatedFormat('d M Y H:i') }}</span>
                </div>

                <dl class="row mb-0">
                    <dt class="col-sm-4 fw-medium">Pemohon</dt>
                    <dd class="col-sm-8">{{ $owner?->user?->name ?? '-' }} <span class="text-muted-ink">&middot; {{ $owner?->department?->name ?? '-' }}</span></dd>
                    <dt class="col-sm-4 fw-medium">Atasan</dt>
                    <dd class="col-sm-8">{{ $owner?->supervisor?->user?->name ?? '-' }}</dd>
                    <dt class="col-sm-4 fw-medium">Alasan</dt>
                    <dd class="col-sm-8" style="white-space: pre-line">{{ $leave->reason }}</dd>
                    <dt class="col-sm-4 fw-medium">Dokumen</dt>
                    <dd class="col-sm-8 mb-0">
                        @if ($leave->attachment_path)
                            <a href="{{ route('leaves.attachment', $leave) }}" target="_blank" rel="noopener"><i class="bi bi-paperclip me-1" aria-hidden="true"></i>Lihat lampiran</a>
                        @else
                            <span class="text-muted-ink">Tidak ada</span>
                        @endif
                    </dd>
                </dl>
            </div>
        </div>

        @if ($leave->decided_at || filled($leave->decision_note))
            <div class="card">
                <div class="card-body">
                    <h2 class="h6">Keputusan</h2>
                    <dl class="row mb-0">
                        @if ($leave->decided_at)
                            <dt class="col-sm-4 fw-medium">Diputuskan oleh</dt>
                            <dd class="col-sm-8">{{ $leave->approver?->name ?? '-' }} <span class="text-muted-ink">&middot; {{ $leave->decided_at->translatedFormat('d M Y H:i') }}</span></dd>
                        @endif
                        <dt class="col-sm-4 fw-medium">Catatan</dt>
                        <dd class="col-sm-8 mb-0" style="white-space: pre-line">{{ $leave->decision_note ?: '-' }}</dd>
                    </dl>
                </div>
            </div>
        @endif
    </div>

    <div class="col-lg-4">
        @if ($canDecide || $canCancel)
            <div class="card">
                <div class="card-body d-grid gap-2">
                    <h2 class="h6 mb-1">Tindakan</h2>

                    @if ($canDecide)
                        <form method="POST" action="{{ route('approvals.approve', $leave) }}" data-ajax data-redirect="{{ route('leaves.show', $leave) }}"
                            data-confirm="Setujui pengajuan {{ $leave->type->label() }} {{ $owner?->user?->name }}?" data-confirm-label="Setujui">
                            @csrf
                            @method('PUT')
                            <button type="submit" class="btn btn-success w-100"><i class="bi bi-check2 me-1" aria-hidden="true"></i>Setujui</button>
                        </form>
                        <button type="button" class="btn btn-outline-danger" data-edit-modal="#rejectModal" data-update-url="{{ route('approvals.reject', $leave) }}" data-values="{}">
                            <i class="bi bi-x-lg me-1" aria-hidden="true"></i>Tolak
                        </button>
                    @endif

                    @if ($canCancel)
                        <form method="POST" action="{{ route('leaves.cancel', $leave) }}" data-ajax data-redirect="{{ route('leaves.show', $leave) }}"
                            data-confirm="{{ $leave->status === \App\Enums\LeaveStatus::Approved ? 'Cabut persetujuan dan batalkan pengajuan ini? Catatan kehadiran terkait akan disesuaikan.' : 'Batalkan pengajuan ini?' }}" data-confirm-label="Batalkan">
                            @csrf
                            <button type="submit" class="btn btn-outline-secondary w-100">{{ $leave->status === \App\Enums\LeaveStatus::Approved ? 'Cabut dan batalkan' : 'Batalkan pengajuan' }}</button>
                        </form>
                    @endif
                </div>
            </div>
        @endif
    </div>
</div>

@if ($canDecide)
    @include('approvals._reject_modal', ['redirect' => route('leaves.show', $leave)])
@endif
@endsection
