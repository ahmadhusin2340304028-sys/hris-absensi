<div class="table-responsive">
    <table class="table table-hover mb-0">
        <thead>
            <tr>
                <th scope="col">Tanggal</th>
                <th scope="col">Shift</th>
                <th scope="col">Masuk</th>
                <th scope="col">Pulang</th>
                <th scope="col">Durasi</th>
                <th scope="col">Terlambat</th>
                <th scope="col">Status</th>
                <th scope="col"><span class="visually-hidden">Foto</span></th>
            </tr>
        </thead>
        <tbody>
            @forelse ($records as $record)
                <tr>
                    <td>{{ $record->attendance_date->translatedFormat('D, d M Y') }}</td>
                    <td>{{ $record->shift?->name ?? '-' }}</td>
                    <td class="tnum">{{ $record->check_in_at?->format('H:i') ?? '-' }}</td>
                    <td class="tnum">
                        @if ($record->check_in_at && ! $record->check_out_at)
                            <span class="text-muted-ink">Belum check-out</span>
                        @else
                            {{ $record->check_out_at?->format('H:i') ?? '-' }}
                        @endif
                    </td>
                    <td class="tnum"><x-minutes :value="$record->work_minutes" /></td>
                    <td class="tnum">{{ $record->late_minutes > 0 ? $record->late_minutes.' m' : '-' }}</td>
                    <td><x-status-badge :status="$record->status" /></td>
                    <td class="text-end text-nowrap">
                        @if ($record->check_in_photo)
                            <a href="{{ route('attendance.photo', [$record, 'masuk']) }}" target="_blank" rel="noopener" class="btn btn-sm btn-outline-secondary" aria-label="Foto masuk {{ $record->attendance_date->toDateString() }}"><i class="bi bi-image" aria-hidden="true"></i></a>
                        @endif
                        @if ($record->check_out_photo)
                            <a href="{{ route('attendance.photo', [$record, 'pulang']) }}" target="_blank" rel="noopener" class="btn btn-sm btn-outline-secondary" aria-label="Foto pulang {{ $record->attendance_date->toDateString() }}"><i class="bi bi-image-fill" aria-hidden="true"></i></a>
                        @endif
                    </td>
                </tr>
            @empty
                <tr>
                    <td colspan="8"><x-empty-state title="Tidak ada catatan" text="Belum ada kehadiran pada bulan atau filter ini." icon="bi-clock-history" /></td>
                </tr>
            @endforelse
        </tbody>
    </table>
</div>

<div class="card-footer bg-white d-flex flex-wrap align-items-center justify-content-between gap-2">
    <span class="small text-muted-ink">{{ $records->total() }} catatan</span>
    @if ($records->hasPages())
        {{ $records->links('pagination::bootstrap-5') }}
    @endif
</div>
