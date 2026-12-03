<div class="table-responsive">
    <table class="table table-hover mb-0">
        <thead>
            <tr>
                <th scope="col">Pemohon</th>
                <th scope="col">Jenis</th>
                <th scope="col">Periode</th>
                <th scope="col" class="text-end">Hari</th>
                <th scope="col">Alasan</th>
                <th scope="col">Status</th>
                <th scope="col"><span class="visually-hidden">Aksi</span></th>
            </tr>
        </thead>
        <tbody>
            @forelse ($requests as $leave)
                <tr>
                    <td>
                        <div class="fw-medium">{{ $leave->employee?->user?->name ?? '-' }}</div>
                        <div class="small text-muted-ink">{{ $leave->employee?->department?->name ?? '-' }}</div>
                    </td>
                    <td><span class="badge text-bg-light border">{{ $leave->type->label() }}</span></td>
                    <td class="small tnum">
                        {{ $leave->start_date->translatedFormat('d M Y') }}
                        @if ($leave->end_date->ne($leave->start_date)) <span class="text-muted-ink">&ndash;</span> {{ $leave->end_date->translatedFormat('d M Y') }} @endif
                    </td>
                    <td class="text-end tnum">{{ $leave->total_days }}</td>
                    <td class="small">
                        {{ \Illuminate\Support\Str::limit($leave->reason, 50) }}
                        @if ($leave->attachment_path)<i class="bi bi-paperclip ms-1" aria-label="Ada lampiran"></i>@endif
                    </td>
                    <td><x-status-badge :status="$leave->status" /></td>
                    <td class="text-end text-nowrap">
                        <a href="{{ route('leaves.show', $leave) }}" class="btn btn-sm btn-outline-secondary" aria-label="Lihat pengajuan {{ $leave->employee?->user?->name }}"><i class="bi bi-eye" aria-hidden="true"></i></a>
                        @if ($leave->status === \App\Enums\LeaveStatus::Pending)
                            <form method="POST" action="{{ route('approvals.approve', $leave) }}" class="d-inline"
                                data-ajax data-refresh="#approvalTable"
                                data-confirm="Setujui pengajuan {{ $leave->type->label() }} {{ $leave->employee?->user?->name }}?" data-confirm-label="Setujui">
                                @csrf
                                @method('PUT')
                                <button type="submit" class="btn btn-sm btn-success" aria-label="Setujui pengajuan {{ $leave->employee?->user?->name }}"><i class="bi bi-check2" aria-hidden="true"></i></button>
                            </form>
                            <button type="button" class="btn btn-sm btn-outline-danger"
                                data-edit-modal="#rejectModal" data-update-url="{{ route('approvals.reject', $leave) }}" data-values="{}"
                                aria-label="Tolak pengajuan {{ $leave->employee?->user?->name }}"><i class="bi bi-x-lg" aria-hidden="true"></i></button>
                        @endif
                    </td>
                </tr>
            @empty
                <tr><td colspan="7"><x-empty-state title="Tidak ada pengajuan" text="Tidak ada pengajuan yang cocok dengan filter ini." icon="bi-check2-square" /></td></tr>
            @endforelse
        </tbody>
    </table>
</div>

<div class="card-footer bg-white d-flex flex-wrap align-items-center justify-content-between gap-2">
    <span class="small text-muted-ink">{{ $requests->total() }} pengajuan</span>
    @if ($requests->hasPages())
        {{ $requests->links('pagination::bootstrap-5') }}
    @endif
</div>
