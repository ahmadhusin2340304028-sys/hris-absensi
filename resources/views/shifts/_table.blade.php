<div class="table-responsive">
    <table class="table table-hover mb-0">
        <thead>
            <tr>
                <th scope="col">Shift</th>
                <th scope="col">Jam kerja</th>
                <th scope="col" class="text-end">Toleransi</th>
                <th scope="col" class="text-end">Lembur setelah</th>
                <th scope="col" class="text-end">Penugasan</th>
                <th scope="col">Status</th>
                <th scope="col"><span class="visually-hidden">Aksi</span></th>
            </tr>
        </thead>
        <tbody>
            @forelse ($shifts as $shift)
                @php($inUse = $shift->assignments_count > 0 || $shift->attendances_count > 0)
                <tr>
                    <td class="fw-medium">{{ $shift->name }}</td>
                    <td class="tnum">
                        {{ $shift->timeRange() }}
                        @if ($shift->is_overnight)<span class="badge rounded-pill bg-info-subtle text-info-emphasis ms-1">Lintas hari</span>@endif
                    </td>
                    <td class="text-end tnum">{{ $shift->late_tolerance_min }} m</td>
                    <td class="text-end tnum">{{ $shift->overtime_after_min > 0 ? $shift->overtime_after_min.' m' : 'Langsung' }}</td>
                    <td class="text-end tnum">{{ $shift->assignments_count }}</td>
                    <td>
                        @if ($shift->is_active)
                            <span class="badge rounded-pill bg-success-subtle text-success-emphasis">Aktif</span>
                        @else
                            <span class="badge rounded-pill bg-secondary-subtle text-secondary-emphasis">Nonaktif</span>
                        @endif
                    </td>
                    <td class="text-end text-nowrap">
                        <button type="button" class="btn btn-sm btn-outline-secondary"
                            data-edit-modal="#shiftModal"
                            data-update-url="{{ route('shifts.update', $shift) }}"
                            data-values="{{ json_encode([
                                'name' => $shift->name,
                                'start_time' => substr($shift->start_time, 0, 5),
                                'end_time' => substr($shift->end_time, 0, 5),
                                'late_tolerance_min' => $shift->late_tolerance_min,
                                'overtime_after_min' => $shift->overtime_after_min,
                                'is_active' => (bool) $shift->is_active,
                            ]) }}"
                            aria-label="Ubah {{ $shift->name }}">
                            <i class="bi bi-pencil" aria-hidden="true"></i>
                        </button>
                        <form method="POST" action="{{ route('shifts.destroy', $shift) }}" class="d-inline"
                            data-ajax data-refresh="#shiftTable"
                            data-confirm="Hapus shift {{ $shift->name }}?" data-confirm-label="Hapus">
                            @csrf
                            @method('DELETE')
                            <button type="submit" class="btn btn-sm btn-outline-danger" @disabled($inUse)
                                title="{{ $inUse ? 'Sudah dipakai. Nonaktifkan saja.' : 'Hapus' }}" aria-label="Hapus {{ $shift->name }}">
                                <i class="bi bi-trash" aria-hidden="true"></i>
                            </button>
                        </form>
                    </td>
                </tr>
            @empty
                <tr><td colspan="7"><x-empty-state title="Tidak ada shift" text="Tambahkan shift agar bisa ditugaskan ke karyawan." icon="bi-clock" /></td></tr>
            @endforelse
        </tbody>
    </table>
</div>

<div class="card-footer bg-white d-flex flex-wrap align-items-center justify-content-between gap-2">
    <span class="small text-muted-ink">{{ $shifts->total() }} shift</span>
    @if ($shifts->hasPages())
        {{ $shifts->links('pagination::bootstrap-5') }}
    @endif
</div>
