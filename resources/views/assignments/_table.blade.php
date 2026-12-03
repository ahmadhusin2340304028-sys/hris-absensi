<div class="table-responsive">
    <table class="table table-hover mb-0">
        <thead>
            <tr>
                <th scope="col">Target</th>
                <th scope="col">Shift</th>
                <th scope="col">Jadwal</th>
                <th scope="col">Berlaku</th>
                <th scope="col">Status</th>
                <th scope="col"><span class="visually-hidden">Aksi</span></th>
            </tr>
        </thead>
        <tbody>
            @forelse ($assignments as $assignment)
                @php([$statusLabel, $statusTone] = $assignment->statusOn($today))
                <tr>
                    <td>
                        <div class="fw-medium">
                            <i class="bi {{ $assignment->employee_id ? 'bi-person' : 'bi-diagram-3' }} me-1 text-muted-ink" aria-hidden="true"></i>{{ $assignment->targetLabel() }}
                        </div>
                        @if ($assignment->employee_id)
                            <div class="small text-muted-ink">{{ $assignment->employee?->department?->name ?? '-' }}</div>
                        @endif
                    </td>
                    <td>
                        <div>{{ $assignment->shift?->name ?? '-' }}</div>
                        @if ($assignment->shift)<div class="small text-muted-ink tnum">{{ $assignment->shift->timeRange() }}</div>@endif
                    </td>
                    <td>
                        <div>{{ $assignment->workSchedule?->name ?? '-' }}</div>
                        @if ($assignment->workSchedule)<div class="small text-muted-ink">{{ $assignment->workSchedule->daysLabel() }}</div>@endif
                    </td>
                    <td class="small tnum">
                        {{ $assignment->effective_from->translatedFormat('d M Y') }}
                        <span class="text-muted-ink">&ndash;</span>
                        {{ $assignment->effective_to?->translatedFormat('d M Y') ?? 'seterusnya' }}
                    </td>
                    <td><span class="badge rounded-pill bg-{{ $statusTone }}-subtle text-{{ $statusTone }}-emphasis">{{ $statusLabel }}</span></td>
                    <td class="text-end text-nowrap">
                        @can('update', $assignment)
                            <a href="{{ route('assignments.edit', $assignment) }}" class="btn btn-sm btn-outline-secondary" aria-label="Ubah penugasan {{ $assignment->targetLabel() }}"><i class="bi bi-pencil" aria-hidden="true"></i></a>
                        @endcan
                        @can('delete', $assignment)
                            <form method="POST" action="{{ route('assignments.destroy', $assignment) }}" class="d-inline"
                                data-ajax data-refresh="#assignmentTable"
                                data-confirm="Hapus penugasan shift {{ $assignment->targetLabel() }}? Karyawan terkait bisa kehilangan jadwal jika tidak ada penugasan lain." data-confirm-label="Hapus">
                                @csrf
                                @method('DELETE')
                                <button type="submit" class="btn btn-sm btn-outline-danger" aria-label="Hapus penugasan {{ $assignment->targetLabel() }}"><i class="bi bi-trash" aria-hidden="true"></i></button>
                            </form>
                        @endcan
                    </td>
                </tr>
            @empty
                <tr><td colspan="6"><x-empty-state title="Tidak ada penugasan" text="Tugaskan shift dan jadwal kerja agar karyawan dapat absen." icon="bi-calendar2-range" /></td></tr>
            @endforelse
        </tbody>
    </table>
</div>

<div class="card-footer bg-white d-flex flex-wrap align-items-center justify-content-between gap-2">
    <span class="small text-muted-ink">{{ $assignments->total() }} penugasan</span>
    @if ($assignments->hasPages())
        {{ $assignments->links('pagination::bootstrap-5') }}
    @endif
</div>
