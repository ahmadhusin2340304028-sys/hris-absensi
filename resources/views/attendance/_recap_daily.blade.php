<div class="table-responsive">
    <table class="table table-hover mb-0">
        <thead>
            <tr>
                <th scope="col">Karyawan</th>
                <th scope="col">Departemen</th>
                <th scope="col">Masuk</th>
                <th scope="col">Pulang</th>
                <th scope="col">Terlambat</th>
                <th scope="col">Status</th>
                <th scope="col"><span class="visually-hidden">Foto</span></th>
            </tr>
        </thead>
        <tbody>
            @forelse ($rows as $employee)
                @php($a = $employee->day_attendance)
                <tr>
                    <td>
                        <div class="fw-medium">{{ $employee->user?->name ?? '-' }}</div>
                        <div class="small text-muted-ink">{{ $employee->employee_number }}</div>
                    </td>
                    <td>{{ $employee->department?->name ?? '-' }}</td>
                    <td class="tnum">{{ $a?->check_in_at?->format('H:i') ?? '-' }}</td>
                    <td class="tnum">{{ $a?->check_out_at?->format('H:i') ?? '-' }}</td>
                    <td class="tnum">{{ $a && $a->late_minutes > 0 ? $a->late_minutes.' m' : '-' }}</td>
                    <td>
                        @if ($a)
                            <x-status-badge :status="$a->status" />
                        @elseif (! $employee->is_working_day)
                            <span class="badge rounded-pill bg-secondary-subtle text-secondary-emphasis">Libur</span>
                        @elseif ($date->isToday())
                            <span class="badge rounded-pill bg-warning-subtle text-warning-emphasis">Belum absen</span>
                        @else
                            <span class="badge rounded-pill bg-danger-subtle text-danger-emphasis">Tanpa catatan</span>
                        @endif
                    </td>
                    <td class="text-end text-nowrap">
                        @if ($a?->check_in_photo)
                            <a href="{{ route('attendance.photo', [$a, 'masuk']) }}" target="_blank" rel="noopener" class="btn btn-sm btn-outline-secondary" aria-label="Foto masuk {{ $employee->user?->name }}"><i class="bi bi-image" aria-hidden="true"></i></a>
                        @endif
                        @if ($a?->check_out_photo)
                            <a href="{{ route('attendance.photo', [$a, 'pulang']) }}" target="_blank" rel="noopener" class="btn btn-sm btn-outline-secondary" aria-label="Foto pulang {{ $employee->user?->name }}"><i class="bi bi-image-fill" aria-hidden="true"></i></a>
                        @endif
                    </td>
                </tr>
            @empty
                <tr><td colspan="7"><x-empty-state title="Tidak ada karyawan" text="Ubah filter pencarian." icon="bi-people" /></td></tr>
            @endforelse
        </tbody>
    </table>
</div>
