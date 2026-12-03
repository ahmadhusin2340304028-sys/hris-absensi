<div class="table-responsive">
    <table class="table table-hover mb-0">
        <thead>
            <tr>
                <th scope="col">Jadwal</th>
                <th scope="col">Hari kerja</th>
                <th scope="col" class="text-end">Penugasan</th>
                <th scope="col"><span class="visually-hidden">Aksi</span></th>
            </tr>
        </thead>
        <tbody>
            @forelse ($schedules as $schedule)
                <tr>
                    <td class="fw-medium">{{ $schedule->name }}</td>
                    <td>{{ $schedule->daysLabel() }}</td>
                    <td class="text-end tnum">{{ $schedule->assignments_count }}</td>
                    <td class="text-end text-nowrap">
                        <button type="button" class="btn btn-sm btn-outline-secondary"
                            data-edit-modal="#scheduleModal"
                            data-update-url="{{ route('schedules.update', $schedule) }}"
                            data-values="{{ json_encode(['name' => $schedule->name, 'work_days' => array_map('intval', $schedule->work_days ?? [])]) }}"
                            aria-label="Ubah {{ $schedule->name }}">
                            <i class="bi bi-pencil" aria-hidden="true"></i>
                        </button>
                        <form method="POST" action="{{ route('schedules.destroy', $schedule) }}" class="d-inline"
                            data-ajax data-refresh="#scheduleTable"
                            data-confirm="Hapus jadwal {{ $schedule->name }}?" data-confirm-label="Hapus">
                            @csrf
                            @method('DELETE')
                            <button type="submit" class="btn btn-sm btn-outline-danger" @disabled($schedule->assignments_count > 0)
                                title="{{ $schedule->assignments_count > 0 ? 'Masih dipakai penugasan' : 'Hapus' }}" aria-label="Hapus {{ $schedule->name }}">
                                <i class="bi bi-trash" aria-hidden="true"></i>
                            </button>
                        </form>
                    </td>
                </tr>
            @empty
                <tr><td colspan="4"><x-empty-state title="Tidak ada jadwal kerja" text="Tambahkan jadwal untuk menentukan hari kerja." icon="bi-calendar-week" /></td></tr>
            @endforelse
        </tbody>
    </table>
</div>

<div class="card-footer bg-white d-flex flex-wrap align-items-center justify-content-between gap-2">
    <span class="small text-muted-ink">{{ $schedules->total() }} jadwal</span>
    @if ($schedules->hasPages())
        {{ $schedules->links('pagination::bootstrap-5') }}
    @endif
</div>
