<div class="table-responsive">
    <table class="table table-hover mb-0">
        <thead>
            <tr>
                <th scope="col">Jenis</th>
                <th scope="col">Periode</th>
                <th scope="col" class="text-end">Hari kerja</th>
                <th scope="col">Alasan</th>
                <th scope="col">Status</th>
                <th scope="col"><span class="visually-hidden">Aksi</span></th>
            </tr>
        </thead>
        <tbody>
            @forelse ($requests as $leave)
                <tr>
                    <td><span class="badge text-bg-light border">{{ $leave->type->label() }}</span></td>
                    <td class="small tnum">
                        {{ $leave->start_date->translatedFormat('d M Y') }}
                        @if ($leave->end_date->ne($leave->start_date)) <span class="text-muted-ink">&ndash;</span> {{ $leave->end_date->translatedFormat('d M Y') }} @endif
                    </td>
                    <td class="text-end tnum">{{ $leave->total_days }}</td>
                    <td class="small">{{ \Illuminate\Support\Str::limit($leave->reason, 60) }}</td>
                    <td>
                        <x-status-badge :status="$leave->status" />
                        @if ($leave->approver && $leave->status !== \App\Enums\LeaveStatus::Cancelled)
                            <div class="small text-muted-ink">oleh {{ $leave->approver->name }}</div>
                        @endif
                    </td>
                    <td class="text-end">
                        <a href="{{ route('leaves.show', $leave) }}" class="btn btn-sm btn-outline-secondary" aria-label="Lihat pengajuan {{ $leave->start_date->toDateString() }}"><i class="bi bi-eye" aria-hidden="true"></i></a>
                    </td>
                </tr>
            @empty
                <tr><td colspan="6"><x-empty-state title="Belum ada pengajuan" text="Pengajuan cuti, izin, atau sakit Anda tahun ini akan tampil di sini." icon="bi-calendar2-check" /></td></tr>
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
